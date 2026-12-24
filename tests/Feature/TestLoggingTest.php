<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use Tests\TestCase;

/**
 * Les tests n'écrivent pas dans storage/logs/laravel.log (le journal du poste de développement
 * resterait illisible) : phpunit.xml choisit le canal « null ». Les tests qui vérifient ce qui est
 * journalisé écoutent l'événement MessageLogged, qui est émis quel que soit le canal.
 */
class TestLoggingTest extends TestCase
{
    public function test_the_default_channel_of_the_tests_discards_everything(): void
    {
        $logger = Log::driver()->getLogger();

        $this->assertInstanceOf(Logger::class, $logger);
        $this->assertNotEmpty($logger->getHandlers());

        foreach ($logger->getHandlers() as $handler) {
            $this->assertInstanceOf(NullHandler::class, $handler);
        }
    }

    public function test_a_log_line_reaches_listeners_but_not_the_log_file(): void
    {
        $file = storage_path('logs/laravel.log');
        clearstatcache();
        $sizeBefore = is_file($file) ? filesize($file) : null;
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message;
        });

        Log::error('Ligne écrite par TestLoggingTest.');

        clearstatcache();
        $this->assertSame(['Ligne écrite par TestLoggingTest.'], $logged);
        $this->assertSame($sizeBefore, is_file($file) ? filesize($file) : null);
    }
}
