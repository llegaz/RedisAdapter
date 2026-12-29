<?php

declare(strict_types=1);

namespace LLegaz\Redis\Tests;

use LLegaz\Redis\RedisAdapter as SUT;
use LLegaz\Redis\RedisClientInterface;
use PHPUnit\Framework\TestCase;

/**
 * @author Laurent LEGAZ <laurent@legaz.eu>
 */
abstract class RedisAdapterTestBase extends TestCase
{
    /** @var RedisAdapter */
    protected SUT $redisAdapter;

    protected array $defaults = [];

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
    }

    /**
     * @inheritdoc
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->defaults = array_merge(RedisClientInterface::DEFAULTS, ['client_id' => 1337]);
    }

    /**
     * @inheritdoc
     */
    #[\Override]
    protected function tearDown(): void
    {
        unset($this->redisAdapter);
    }

    protected function assertDefaultContext()
    {
        $this->assertEquals($this->defaults, $this->redisAdapter->getContext());
    }

    protected function assertNotDefaultContext()
    {
        $this->assertNotEquals($this->defaults, $this->redisAdapter->getContext());
    }

    public function testPrintRedisClient()
    {
        if (!TestState::$adapterClassDisplayed) {
            TestState::$adapterClassDisplayed = true;
            fwrite(STDERR, PHP_EOL);
            dump($this->getSelfClient()->toString() . ' adapter used.');
        }
        $this->assertTrue(TestState::$adapterClassDisplayed);
    }

    abstract protected function getSelfClient(): RedisClientInterface;
}
