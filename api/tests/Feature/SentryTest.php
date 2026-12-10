<?php

use Illuminate\Support\Facades\Route;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;

/** Binds a Sentry client that keeps events in memory instead of sending them. */
function fakeSentry(): ArrayObject
{
    $events = new ArrayObject;
    $transport = new class($events) implements TransportInterface
    {
        public function __construct(private ArrayObject $events) {}

        public function send(Event $event): Result
        {
            $this->events->append($event);

            return new Result(ResultStatus::success(), $event);
        }

        public function close(?int $timeout = null): Result
        {
            return new Result(ResultStatus::success());
        }
    };

    $client = ClientBuilder::create(['dsn' => 'https://public@sentry.example.com/1'])
        ->setTransport($transport)
        ->getClient();
    SentrySdk::setCurrentHub(new Hub($client));

    return $events;
}

it('reports an unhandled exception to Sentry', function () {
    $events = fakeSentry();
    Route::get('/api/test-boom', fn () => throw new RuntimeException('boom'));

    $this->getJson('/api/test-boom')->assertServerError();

    expect($events)->toHaveCount(1)
        ->and($events[0]->getExceptions()[0]->getValue())->toBe('boom');
});

it('does not report expected client errors', function () {
    $events = fakeSentry();

    $this->getJson('/api/does-not-exist')->assertNotFound();
    $this->getJson('/api/admin/me')->assertUnauthorized();
    $this->postJson('/api/admin/login', [])->assertUnprocessable();

    expect($events)->toHaveCount(0);
});

it('is off when no DSN is configured', function () {
    expect(config('sentry.dsn'))->toBeNull()
        ->and(app('sentry')->getClient()?->getOptions()->getDsn())->toBeNull();
});
