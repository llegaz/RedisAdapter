<?php

declare(strict_types=1);

namespace LLegaz\Redis;

use Redis;

/**
 * PHP Redis Adapter
 *
 * @todo maybe we could / should unify returns system here with facade / adapter like mechanism ?
 *      (I need help with all those pattern I mix everything..)
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class RedisClient extends Redis implements RedisClientInterface
{
    private bool $isConnected = false;
    private bool $isPersistent = false;
    private ?string $persistent = null;
    private string $con = '';
    private ?string $pwd = null;
    private int $port;

    public function __construct(array $conf)
    {
        if (isset($conf['persistent']) && $conf['persistent'] && strlen($conf['persistent'])) {
            $this->isPersistent = true;
            $this->persistent = $conf['persistent'];
        }
        if (isset($conf['scheme']) && strlen($conf['scheme'])) {
            $this->con .= $conf['scheme'];
        } else {
            $this->con .= self::DEFAULTS['scheme'];
        }
        $this->con .= '://';
        if (!isset($conf['host']) || !strlen($conf['host']) || !isset($conf['port']) || ($this->port = intval($conf['port'])) < 0) {
            throw new LogicException('Host and port should be set properly');
        }
        $this->con .= $conf['host'];
        if (isset($conf['password'])) {
            $this->pwd = $conf['password'];
        }
    }

    public function disconnect(): void
    {
        $this->close();
    }

    public function launchConnection(): bool
    {
        if ($this->isPersistent) {
            $this->isConnected = parent::pconnect($this->con, $this->port, self::TIMEOUT, $this->persistent);
        } else {
            $this->isConnected = parent::connect($this->con, $this->port, self::TIMEOUT);
        }

        if ($this->pwd) {
            try {
                $this->isConnected = parent::auth($this->pwd);
            } catch (\Throwable $t) {
                $this->isConnected = false;
            }
        }

        return $this->isConnected;
    }

    public function isConnected(): bool
    {
        return $this->isConnected;
    }

    public function isPersistent(): bool
    {
        return $this->isPersistent;
    }

    public function toString(): string
    {
        return self::PHP_REDIS;
    }

    public function __toString(): string
    {
        return self::PHP_REDIS;
    }

    /**
     * @todo maybe handle TTLs in another way to have a per key TTL basis.
     *
     * @param array $data a key/value pairs array to store in redis
     * @param int $ttl  Time To Live for all the associated data
     * @return bool
     */
    public function multipleSet(array $data, ?int $ttl = null): bool
    {
        $redisResponse = false;

        $this->multi(Redis::PIPELINE); // begin transaction
        $redisResponse = $this->mset($data);
        if (!is_null($ttl) && $ttl >= 0) {
            foreach ($data as $key => $value) {
                $this->expire($key, $ttl);
            }
        }
        $this->exec();

        return $redisResponse !== false;
    }

    /**
    * @param string $key
    * @param int $ttl
     * @return int|bool
     */
    public function expire($key, $ttl, ?string $mode = null): Redis|bool
    {
        return parent::expire($key, $ttl);
    }

    /**
    * @param string $key
    * @param string $field
     * @return string|null|false
     */
    public function hget($key, $field): ?string
    {
        $result = parent::hget($key, $field);

        return $result === false ? null : $result;
    }

    /**
    * @param string $key
    * @param string $fields
     * @return array|false
     */
    public function hmget($key, $fields): array|false
    {
        return parent::hmget($key, $fields);
    }

    /**
    * @param string $key
    * @param string $field
     * @return int|bool
     */
    public function hexists($key, $field): bool|Redis
    {
        return parent::hexists($key, $field);
    }

    /**
    * @param string $key
     * @return int
     */
    public function incr($key, int $by = 1): Redis|int|false
    {
        return parent::incr($key);
    }

}
