<?php

declare(strict_types=1);

namespace LLegaz\Redis\Tests\Unit;

use LLegaz\Redis\Exception\ConnectionLostException;
use LLegaz\Redis\Exception\UnexpectedException;
use LLegaz\Redis\Logger\NullLogger;
use LLegaz\Redis\PredisClient;
use LLegaz\Redis\RedisAdapter as SUT;
use LLegaz\Redis\RedisClientInterface;
use LLegaz\Redis\Tests\TestState;
use Predis\Response\Status;

/**
 * Units using predis client
 *
 *
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
class RedisAdapterTest extends \LLegaz\Redis\Tests\RedisAdapterTestBase
{
    protected RedisClientInterface $predisClient;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->predisClient = $this->getMockBuilder(PredisClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['disconnect', 'executeCommand'])
            ->addMethods(['ping', 'select' , 'client'])
            ->getMock()
        ;
        $this->predisClient
            ->expects($this->any())
            ->method('disconnect')
            ->willReturnSelf()
        ;
        $this->predisClient
            ->expects($this->any())
            ->method('ping')
            ->willReturn(new Status('PONG'))
        ;
        $this->redisAdapter = new SUT(
            RedisClientInterface::DEFAULTS['host'],
            RedisClientInterface::DEFAULTS['port'],
            null,
            RedisClientInterface::DEFAULTS['scheme'],
            RedisClientInterface::DEFAULTS['database'],
            RedisClientInterface::DEFAULTS['persistent'],
            $this->predisClient,
            new NullLogger()
        );
        \LLegaz\Redis\RedisClientsPool::setOracle($this->defaults);
        $this->assertDefaultContext();
        //$this->redisAdapter->setParanoid(false);

        if (!TestState::$adapterClassDisplayed) {
            TestState::$adapterClassDisplayed = true;
            fwrite(STDERR, PHP_EOL);
            dump($this->redisAdapter->getRedis()->toString() . ' adapter used.');
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        unset($this->predisClient);
    }

    public function testDummy()
    {
        $this->assertTrue(true);
    }

    public function testIsConnected()
    {
        $this->predisClient->expects($this->once())
                ->method('ping')
                ->willReturn(new Status('PONG'))
        ;

        $this->assertTrue($this->redisAdapter->isConnected());
        $this->assertDefaultContext();
    }

    public function testSelectDB()
    {
        $this->predisClient->expects($this->once())
                ->method('select')
                ->willReturn(new Status('OK'))
        ;

        $this->assertTrue($this->redisAdapter->selectDatabase(42));
        $this->assertNotDefaultContext();
    }

    public function testClientList()
    {
        $this->predisClient->expects($this->once())
            ->method('client')
            ->with('list')
            ->willReturn([])
        ;

        $this->assertTrue(is_array($this->redisAdapter->clientList()));
        $this->assertDefaultContext();
    }

    /**
     * @expectedException LLegaz\Redis\Exception\ConnectionLostException
     */
    public function testSelectDBException()
    {
        $this->predisClient->expects($this->once())
            ->method('ping')
            ->willThrowException(new \Exception('Tests suite\'s Exception'))
        ;

        $this->expectException(ConnectionLostException::class);
        $this->redisAdapter->selectDatabase(42);
    }

    /**
     * @expectedException LLegaz\Redis\Exception\UnexpectedException
     */
    public function testSelectDBUnexpectedException()
    {
        $this->predisClient->expects($this->once())
            ->method('select')
            ->willThrowException(new \Exception('Tests suite\'s Exception'))
        ;

        $this->expectException(UnexpectedException::class);
        $this->redisAdapter->selectDatabase(42);
    }

    /**
     * @expectedException \LogicException
     */
    public function testSelectDBLogicException()
    {
        $this->expectException(\LogicException::class);
        $this->redisAdapter->selectDatabase(-42);
    }

    /**
     * @expectedException LLegaz\Redis\Exception\ConnectionLostException
     */
    public function testClientListException()
    {
        $this->predisClient->expects($this->once())
            ->method('ping')
            ->willThrowException(new \Exception('Tests suite\'s Exception'))
        ;

        $this->expectException(ConnectionLostException::class);
        $this->redisAdapter->clientList();
    }

    /**
     * @expectedException LLegaz\Redis\Exception\UnexpectedException
     */
    public function testClientListUnexpectedException()
    {
        $this->predisClient->expects($this->once())
            ->method('client')
            ->with('list')
            ->willThrowException(new \Exception('Tests suite\'s Exception'))
        ;

        $this->expectException(UnexpectedException::class);
        $this->redisAdapter->clientList();
    }

    public function testCheckIntegrity()
    {
        if ($this->redisAdapter->amiParanoid()) {
            $this->predisClient->expects($this->once())
                ->method('select')
                ->with(0)
                ->willReturn(new Status('OK'))
            ;
        } else {
            $this->predisClient->expects($this->never())->method('select');
        }

        $this->assertTrue($this->redisAdapter->checkIntegrity());
        $this->assertDefaultContext();
    }

    public function testCheckIntegritySwitchDB()
    {
        if ($this->redisAdapter->amiParanoid()) {
            $this->predisClient->expects($this->exactly(2))
                    ->method('select')
                    ->with(10)
                    ->willReturn(new Status('OK'))
            ;
        } else {
            $this->predisClient->expects($this->once())
                    ->method('select')
                    ->with(10)
                    ->willReturn(new Status('OK'))
            ;
        }

        $this->assertTrue($this->redisAdapter->selectDatabase(10));
        $this->assertTrue($this->redisAdapter->checkIntegrity());
        $this->assertNotDefaultContext();
    }

    public function testCheckIntegrityException()
    {
        if ($this->redisAdapter->amiParanoid()) {
            $this->predisClient->expects($this->once())
                ->method('select')
                ->with(0)
                ->willThrowException(new \Exception('Tests suite\'s Exception'))
            ;
            $this->assertFalse($this->redisAdapter->checkIntegrity());
        } else {
            $this->predisClient->expects($this->never())->method('select');
            $this->assertTrue($this->redisAdapter->checkIntegrity());
        }
    }

    protected function getSelfClient(): RedisClientInterface
    {
        return $this->predisClient;
    }

}
