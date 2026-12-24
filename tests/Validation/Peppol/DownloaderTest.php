<?php

declare(strict_types=1);

namespace IntrAgile\EInvoicing\Tests\Validation\Peppol;

use IntrAgile\EInvoicing\Validation\Peppol\Downloader;
use IntrAgile\EInvoicing\Validation\Peppol\PeppolSources;
use IntrAgile\EInvoicing\Validation\Peppol\StreamOpener;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DownloaderTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function nonHttpsUrls(): array
    {
        return [
            'http' => ['http://raw.githubusercontent.com/OpenPEPPOL/peppol-bis-invoice-3/3.0.22/rules/sch/CEN-EN16931-UBL.sch'],
            'file' => ['file:///etc/hosts'],
            'plain path' => ['/etc/hosts'],
            'upper-case scheme' => ['HTTP://example.com/'],
        ];
    }

    #[DataProvider('nonHttpsUrls')]
    public function test_refuses_anything_but_https(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('https');

        (new Downloader)->get($url);
    }

    #[Group('network')]
    public function test_downloads_the_pinned_rule_files(): void
    {
        $downloader = new Downloader;

        foreach (PeppolSources::all() as $source) {
            self::assertSame($source['sha256'], hash('sha256', $downloader->get(PeppolSources::BASE_URL.$source['file'])), $source['file']);
        }
    }

    public function test_refuses_redirect_to_http(): void
    {
        $opener = new ScriptedStreamOpener([
            [['HTTP/1.1 302 Found', 'Location: http://example.com/rules.sch'], ''],
        ]);

        try {
            (new Downloader(opener: $opener))->get('https://example.com/start');
            self::fail('A redirect to http:// must be refused.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Only https:// URLs are downloaded; "http://example.com/rules.sch" is not one.', $exception->getMessage());
        }
        // The refused target is never opened.
        self::assertSame(['https://example.com/start'], $opener->urls);
    }

    public function test_stops_after_three_redirects(): void
    {
        $opener = new ScriptedStreamOpener(array_fill(0, 5, [['HTTP/1.1 302 Found', 'Location: https://example.com/next'], '']));

        try {
            (new Downloader(opener: $opener))->get('https://example.com/start');
            self::fail('A fourth redirect must be refused.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('more than 3 redirects', $exception->getMessage());
        }
        self::assertCount(4, $opener->urls);
    }

    public function test_relative_location_stays_on_same_host(): void
    {
        $opener = new ScriptedStreamOpener([
            [['HTTP/1.1 301 Moved Permanently', 'Location: /moved/rules.sch'], ''],
            [['HTTP/1.1 200 OK', 'Content-Type: text/plain'], 'payload'],
        ]);

        $body = (new Downloader(opener: $opener))->get('https://example.com:8443/start');

        self::assertSame('payload', $body);
        self::assertSame(['https://example.com:8443/start', 'https://example.com:8443/moved/rules.sch'], $opener->urls);
    }

    public function test_aborts_above_size_limit(): void
    {
        $opener = new ScriptedStreamOpener([
            [['HTTP/1.1 200 OK'], str_repeat('x', 1001)],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('larger than 1000 bytes');

        (new Downloader(maxBytes: 1000, opener: $opener))->get('https://example.com/big');
    }

    public function test_times_out_with_slow_body(): void
    {
        $opener = new ScriptedStreamOpener([
            [['HTTP/1.1 200 OK'], 'slow body'],
        ]);
        $now = 0.0;
        $clock = static function () use (&$now): float {
            $now += 31.0;

            return $now;
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('timed out');

        (new Downloader(opener: $opener, clock: $clock, attempts: 1))->get('https://example.com/slow');
    }

    public function test_non_200_names_status(): void
    {
        $opener = new ScriptedStreamOpener([
            [['HTTP/1.1 404 Not Found'], 'missing'],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP status 404');

        (new Downloader(opener: $opener))->get('https://example.com/missing');
        self::assertCount(1, $opener->urls);
    }

    public function test_retries_a_failed_connection(): void
    {
        $opener = new ScriptedStreamOpener([false, [['HTTP/1.1 200 OK'], 'body']]);
        $pauses = [];

        $body = (new Downloader(opener: $opener, sleep: self::recorder($pauses)))->get('https://example.com/file');

        self::assertSame('body', $body);
        self::assertSame(['https://example.com/file', 'https://example.com/file'], $opener->urls);
        self::assertSame([1], $pauses);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function transientStatuses(): array
    {
        return ['too many requests' => [429], 'server error' => [500], 'unavailable' => [503]];
    }

    #[DataProvider('transientStatuses')]
    public function test_retries_a_transient_status(int $status): void
    {
        $opener = new ScriptedStreamOpener([[["HTTP/1.1 {$status} Busy"], ''], [['HTTP/1.1 200 OK'], 'body']]);
        $pauses = [];

        $body = (new Downloader(opener: $opener, sleep: self::recorder($pauses)))->get('https://example.com/file');

        self::assertSame('body', $body);
        self::assertSame([1], $pauses);
    }

    public function test_retries_a_timed_out_read(): void
    {
        $opener = new ScriptedStreamOpener([[['HTTP/1.1 200 OK'], 'slow'], [['HTTP/1.1 200 OK'], 'fast']]);
        $now = 0.0;
        $calls = 0;
        $clock = static function () use (&$now, &$calls): float {
            // The first read (deadline, then one check) overruns; later reads stay in time.
            $calls++;
            $now += $calls === 2 ? 31.0 : 0.0;

            return $now;
        };
        $pauses = [];

        $body = (new Downloader(opener: $opener, clock: $clock, sleep: self::recorder($pauses)))->get('https://example.com/file');

        self::assertSame('fast', $body);
        self::assertSame([1], $pauses);
    }

    public function test_gives_up_after_the_last_attempt(): void
    {
        $opener = new ScriptedStreamOpener([]);
        $pauses = [];

        try {
            (new Downloader(opener: $opener, sleep: self::recorder($pauses)))->get('https://example.com/file');
            self::fail('The download should have failed.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('the connection could not be opened', $exception->getMessage());
            self::assertStringContainsString('(tried 3 times)', $exception->getMessage());
        }
        self::assertCount(3, $opener->urls);
        self::assertSame([1, 2], $pauses);
    }

    public function test_does_not_retry_a_size_limit(): void
    {
        $opener = new ScriptedStreamOpener([[['HTTP/1.1 200 OK'], str_repeat('x', 11)], [['HTTP/1.1 200 OK'], 'x']]);
        $pauses = [];

        try {
            (new Downloader(maxBytes: 10, opener: $opener, sleep: self::recorder($pauses)))->get('https://example.com/big');
            self::fail('The download should have failed.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('larger than 10 bytes', $exception->getMessage());
        }
        self::assertCount(1, $opener->urls);
    }

    public function test_needs_at_least_one_attempt(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Downloader(attempts: 0);
    }

    /**
     * A sleep replacement that records the requested pauses instead of waiting.
     *
     * @param  list<int>  $pauses
     * @return \Closure(int): void
     */
    private static function recorder(array &$pauses): \Closure
    {
        return static function (int $seconds) use (&$pauses): void {
            $pauses[] = $seconds;
        };
    }
}

/**
 * Replays canned responses from in-memory streams and records the requested URLs.
 */
final class ScriptedStreamOpener implements StreamOpener
{
    /** @var list<string> */
    public array $urls = [];

    /**
     * @param  list<array{list<string>, string}|false>  $responses  headers and body of each response in
     *                                                              order; false for a connection that fails
     */
    public function __construct(private array $responses) {}

    public function open(string $url, int $timeoutSeconds): array|false
    {
        $this->urls[] = $url;
        $response = array_shift($this->responses);
        if ($response === null || $response === false) {
            return false;
        }
        [$headers, $body] = $response;
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            return false;
        }
        fwrite($stream, $body);
        rewind($stream);

        return [$headers, $stream];
    }
}
