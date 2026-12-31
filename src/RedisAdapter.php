<?php

declare(strict_types=1);

namespace LLegaz\Redis;

use LLegaz\Redis\Exception\ConnectionLostException;
use LLegaz\Redis\Exception\LocalIntegrityException;
use LLegaz\Redis\Exception\UnexpectedException;
use LLegaz\Redis\Logger\DebugLogger;
use LLegaz\Redis\Utils\Paths;
use LogicException;
use Predis\Response\Status;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * This class isn't really an adapter, it is a <b>GATEWAY</b>.
 * (see <a href="https://martinfowler.com/articles/gateway-pattern.html">Martin Fowler, Gateway Pattern</a>).
 * @link https://martinfowler.com/articles/gateway-pattern.html
 *
 *
 * The goal here is to adapt use of either Predis client or native PHP Redis client in a transparently way.
 * Those are the real adaptees, their respective classes are extended to adapt them for this class, the gateway
 * to encapsulate one of them and use one or the other indifferently depending on environment.
 *
 * It will use preferably PHP Redis if available (extension installed), or else fallback on predis.
 *
 *
 * This class settles base for other projects based on it (PSR-6 Cache and so on)
 *
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class RedisAdapter implements LoggerAwareInterface
{
    /**
     * current redis client in use
     *
     */
    private ?RedisClientInterface $client = null;

    protected ?LoggerInterface $logger = null;

    /**
     * current redis client <b>context</b> in use
     *
     */
    private array $context = [];

    private ?string $lastErrorMsg = null;

    private ?float $lastPing = null;

    /**
     * Do we check for database integrity ? default = always
     *
     * @var bool
     */
    protected bool $paranoid = true;

    /**
     *
     * @param string $host
     * @param int $port
     * @param string|null $pwd
     * @param string $scheme
     * @param int $db
     * @param bool $persistent
     * @param RedisClientInterface|null $client
     * @param LoggerInterface|null $logger
     * @throws LocalIntegrityException
     */
    public function __construct(
        string $host = RedisClientInterface::DEFAULTS['host'],
        int $port = RedisClientInterface::DEFAULTS['port'],
        ?string $pwd = null,
        string $scheme = RedisClientInterface::DEFAULTS['scheme'],
        int $db = RedisClientInterface::DEFAULTS['database'],
        bool $persistent = false,
        ?RedisClientInterface $client = null,
        ?LoggerInterface $logger = null
    ) {
        if ($logger) {
            $this->logger = $logger;
        } elseif (defined('LLEGAZ_DEBUG') && LLEGAZ_DEBUG) {
            $this->logger = new DebugLogger();
        }
        $this->context = [
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'database' => $db,
            /**
             * be ↓↓↓ careful ↓↓↓ with persistent connection
             * see https://github.com/predis/predis/issues/178#issuecomment-45851451
             */
            'persistent' => $persistent,
        ];
        if ($pwd && strlen($pwd)) {
            $this->context['password'] = $pwd;
        }
        if ($client instanceof RedisClientInterface) {
            // for the sake of units
            $this->client = $client;
            $this->context['client_id'] = 1337;
        } else {
            RedisClientsPool::init();
            $this->client = RedisClientsPool::getClient($this->context);

            /****
             * @todo rework here (exception handling + on wrong creds authentication : mb introduce new exception class)
             *       uncomment below to start investigate this problem..
             */
            //try {
            $this->context['client_id'] = $this->getRedisClientID();
            /*} catch (Throwable $t) {
                $this->formatException($t);
            }*/

            if (!$this->checkIntegrity()) {
                $this->throwLIEx();
            }

        }
    }

    /**
     * I know it's useless but I want it like this ! (maybe I'm Javascript ??!)
     *
     * => persistent connections in worker context are never called
     */
    public function __destruct()
    {
        if ($this->client instanceof RedisClientInterface) {
            if (!$this->client->isPersistent()) {
                $this->client->disconnect();
                unset($this->client);
            }
        }
    }

    /**
     *
     * @param int $db
     * @return bool
     * @throws ConnectionLostException
     * @throws LogicException
     * @throws UnexpectedException
     */
    public function selectDatabase(int $db): bool
    {
        if ($db < 0) {
            throw new LogicException('Databases are identified with unsigned integer');
        }
        if (!$this->isConnected()) {
            $this->throwCLEx();
        }

        try {
            /**
             * @todo handle errors ERR DB index is out of range
             */
            $redisResponse = $this->client->select($db);
            $this->context['database'] = $db;
        } catch (Throwable $e) {
            $redisResponse = null;
            $this->formatException($e);
        } finally {
            if (is_null($redisResponse)) {
                $this->throwUEx();
            } else {

                return ($redisResponse instanceof Status && $redisResponse->getPayload() === 'OK') ? true : ($redisResponse === true);
            }
        }
    }

    /**
     *
     * @return array
     * @throws ConnectionLostException
     * @throws UnexpectedException
     */
    public function clientList(): array
    {
        if (!$this->isConnected()) {
            $this->throwCLEx();
        }

        try {
            $list = $this->client->client('list');
        } catch (Throwable $e) {
            $this->formatException($e);
            $this->throwUEx();
        }

        return $list;
    }

    /**
     *
     * @return bool
     * @throws ConnectionLostException
     */
    public function isConnected(): bool
    {
        $ping = false;

        // simulate predis delayed connection
        if (!$this->client->isConnected() && !$this->client->launchConnection()) {

            return false;
        }

        try {
            $newPing = microtime(true);
            if (!$this->lastPing || (0.45 - ($newPing - $this->lastPing)) < 0) {
                $ping = $this->client->ping();
                $this->lastPing = $newPing;
            } else {
                // already pinged recently (within 450ms)
                $ping = true;
            }
        } catch (Throwable $e) {
            /**
             * php-redis never goes here if clients aren't properly connected (but predis does)
             */
            $this->formatException($e);
        } finally {
            if ($ping instanceof Status) {
                return ('PONG' === $ping->getPayload());
            }

            return $ping;
        }
    }

    /**
     * constructor helper
     */
    public static function createRedisAdapter(array $conf): static
    {
        $host = $conf['host'] ?? RedisClientInterface::DEFAULTS['host'];
        $port = $conf['port'] ?? RedisClientInterface::DEFAULTS['port'];
        $pwd = $conf['password'] ?? null;
        $scheme = $conf['scheme'] ?? RedisClientInterface::DEFAULTS['scheme'];
        $db = $conf['database'] ?? RedisClientInterface::DEFAULTS['database'];
        $p = $conf['persistent'] ?? RedisClientInterface::DEFAULTS['persistent'];

        return new self($host, $port, $pwd, $scheme, $db, $p);
    }

    /**
     * Ensure the shared Redis client is on the database expected by this instance.
     *
     * The database is selected again rather than read from CLIENT LIST:
     * SELECT is idempotent, cheaper, and only concerns our own connection.
     *
     * Skipped (returns true) when paranoid mode does not apply.
     *
     * @return bool false if the database could not be selected (error is logged)
     * @throws ConnectionLostException
     */
    public function checkIntegrity(): bool
    {
        if (!$this->amiParanoid()) {
            return true;
        }

        try {
            return $this->selectDatabase($this->context['database']);
        } catch (ConnectionLostException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->formatException($e);

            return false;
        }
    }

    /**
     * The CLIENT LIST command returns information and statistics about the client <b>connections</b> server in a mostly human readable format.
     *
     * return client context stored "remotely" on redis server
     *
     * @deprecated no longer used by checkIntegrity(), will be removed in the next major version
     * @return array
     * @throws LogicException
     */
    public function getClientCtxtFromRemote(): array
    {
        $list = $this->clientList();
        while (count($list)) {
            $context = array_pop($list);
            if (!isset($context['id']) || !isset($context['db']) || !isset($context['cmd'])) {
                throw new LogicException('redis server returned inconsistent data');
            }
            if ($this->client->isPersistent()) {
                if (intval($context['id']) === $this->context['client_id']) {
                    return $context;
                }
            } else {
                /**
                 * @todo find a better workaround
                 */
                if (strpos($context['cmd'], 'client') === 0) {
                    return $context;
                }
            }
        }

        if (!$context) {
            throw new LogicException('redis server returned no data');
        }

        return $context;
    }

    /**
     * @throws ConnectionLostException
     */
    protected function throwCLEx(): void
    {
        if ($this->lastErrorMsg) {
            throw new ConnectionLostException($this->lastErrorMsg);
        }

        throw new ConnectionLostException();
    }

    /**
     * @throws LocalIntegrityException
     */
    protected function throwLIEx(): void
    {
        if ($this->lastErrorMsg) {
            throw new LocalIntegrityException($this->lastErrorMsg);
        }

        throw new LocalIntegrityException();
    }

    /**
     * @throws UnexpectedException
     */
    protected function throwUEx(): void
    {
        if ($this->lastErrorMsg) {
            throw new UnexpectedException($this->lastErrorMsg);
        }

        throw new UnexpectedException();
    }

    /**
     * - Never throws. -
     *
     * @param Throwable $t
     */
    protected function formatException(Throwable $t): void
    {
        $debug = '';
        $this->lastErrorMsg = $t::class . ': ' . $t->getMessage();
        try {
            $file = Paths::shorten($t->getFile()); // called first for Paths::init
            if (defined('LLEGAZ_DEBUG') && LLEGAZ_DEBUG) {
                $debug = PHP_EOL . '[---STACK TRACE---]' . PHP_EOL .
                    Paths::shortenInText($t->getTraceAsString()) .
                    PHP_EOL . '[---STACK TRACE---]' . PHP_EOL;
            }
            $this->lastErrorMsg = sprintf(
                '%s' . PHP_EOL . '%s was thrown in %s at line %s' . PHP_EOL . 'with message:' . PHP_EOL . '%s',
                $debug,
                $t::class,
                $file,
                $t->getLine(),
                $t->getMessage()
            );

            $this->logger?->log('error', $this->lastErrorMsg);
        } catch (Throwable $e) {
            // logging must never break the cache
            error_log(sprintf(
                '[warning] formatException failed: %s: %s | original error: %s: %s',
                $e::class,
                $e->getMessage(),
                $t::class,
                $t->getMessage()
            ));
        }
    }

    public function mset(array $data, ?int $ttl = null): bool
    {
        return $this->client->multipleSet($data, $ttl);
    }

    /**
     *
     * @param type $key
     * @param type $ttl
     * @param string|null $mode redis version >7.0 flags ('NX', 'XX', 'GT', 'LT').
     * @return bool
     */
    public function expire(string $key, int $ttl, ?string $mode = null): bool
    {
        $ret = $this->client->expire($key, $ttl);
        if ($ret === 0 || $ret === false) {
            $ret = false;
        } else {
            $ret = true;
        }

        return $ret;
    }

    public function incr(string $key, int $by = 1): bool
    {
        if ($by === 1) {
            $ret = $this->client->incr($key);
        } elseif ($this->client->toString() === RedisClientInterface::PHP_REDIS) {
            $ret = $this->client->incrBy($key, $by);
        } else {
            $ret = $this->client->incrby($key, $by);
        }

        if ($ret < 1 || $ret === false) {
            $ret = false;
        } else {
            $ret = true;
        }

        return $ret;
    }

    /**
     * check the client <b>connection</b> ID stored by remote Redis server
     *
     * @deprecated no longer used by checkIntegrity(), will be removed in the next major version
     * @param mixed $mixed
     * @return bool
     */
    public function checkRedisClientId($mixed = null): bool
    {
        if ($mixed === null) {
            $mixed = $this->getClientCtxtFromRemote()['id'];
        }

        return (intval($mixed) === $this->context['client_id']);
    }

    /**
     * check the client DB stored by remote Redis server
     *
     * @deprecated no longer used by checkIntegrity(), will be removed in the next major version
     * @param mixed $mixed  the payload['db'] returned by CLIENT LIST command
     *                     (normally a string with predis, int with phpredis)
     * @return bool
     */
    public function checkRedisClientDB($mixed = null): bool
    {
        if ($mixed === null) {
            $mixed = $this->getClientCtxtFromRemote()['db'];
        }

        return (intval($mixed) === $this->context['database']);
    }

    /**
     * PHPUnit getter
     *
     * @return array
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Redis client getter
     *
     * @todo protect this (and find a little workaround for the tests)
     *
     * @return RedisClientInterface
     */
    public function getRedis(): RedisClientInterface
    {
        /**
         * @todo the f you don't have isConnect here !
         *       + you should purge not connected client from pool
         */
        return $this->client;
    }


    /**
     * PHPUnit DI setter
     *
     * @param RedisClientInterface $client php-redis or predis client
     * @return RedisAdapter
     */
    public function setRedis(RedisClientInterface $client): static
    {
        $this->client = $client;

        return $this;
    }

    /**
     * return a hash of the redis client used by this adapter
     *
     * @return string
     */
    public function getID(): string
    {
        return spl_object_hash($this->client);
    }

    public function __toString(): string
    {
        // return print_r($this, true); // a bit overkill
        return get_class($this) . ' - ' . $this->getID();
    }

    /**
     * fetch id managed by remote Redis server for the ongoing <b>connection</b>
     * (and thus client used here).
     *
     * @return int
     * @throws ConnectionLostException
     */
    public function getRedisClientID(): int
    {
        if (!$this->isConnected()) {
            $this->throwCLEx();
        }

        return intval($this->client->client('id'));
    }

    #[\Override]
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * Do we check for database integrity ? default = always
     *
     * you can disable all those integrity checks for performance purpose (at your own risks)
     *
     * @param bool $paranoid
     * @return self
     */
    public function setParanoid(bool $paranoid = true): static
    {
        $this->paranoid = $paranoid;

        return $this;
    }

    /**
     * if we are the only concrete class (adapter, cache, whatever) using this redis client
     * (that is to say RedisClientsPool::getOracle($this->context) = 1) then we can be assured
     * that our previously set, selected database didn't change and that we are in the right
     * <b>key / value space</b>.
     *
     * @return bool
     */
    public function amiParanoid(): bool
    {
        return $this->paranoid ? RedisClientsPool::getOracle($this->context) > 1 : false;
    }
}
