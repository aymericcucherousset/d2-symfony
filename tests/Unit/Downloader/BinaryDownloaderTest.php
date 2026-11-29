<?php

declare(strict_types=1);

namespace Aymericcucherousset\D2Symfony\Tests\Unit\Downloader;

use Aymericcucherousset\D2Symfony\Core\Exception\InvalidArgumentException;
use Aymericcucherousset\D2Symfony\Downloader\BinaryDownloader;
use Aymericcucherousset\D2Symfony\Downloader\Exception\ChecksumMismatchException;
use Aymericcucherousset\D2Symfony\Downloader\Exception\DownloadException;
use Aymericcucherousset\D2Symfony\Downloader\Platform;
use Aymericcucherousset\D2Symfony\Tests\Fixtures\FakeD2Release;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class BinaryDownloaderTest extends TestCase
{
    private string $dir;
    private FakeD2Release $release;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/d2-downloader-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->release = new FakeD2Release($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testItDownloadsVerifiesAndInstallsTheBinary(): void
    {
        $downloader = $this->downloader($this->release->client());

        self::assertFalse($downloader->isInstalled());
        $path = $downloader->download();

        self::assertSame($this->dir.'/install/v9.9.9/d2', $path);
        self::assertSame($path, $downloader->getBinaryPath());
        self::assertSame(FakeD2Release::BINARY, file_get_contents($path));
        if ('\\' !== \DIRECTORY_SEPARATOR) {
            self::assertTrue(is_executable($path));
        }
        self::assertTrue($downloader->isInstalled());
        self::assertSame([
            'https://example.com/releases/v9.9.9/SHA256SUMS',
            'https://example.com/releases/v9.9.9/'.FakeD2Release::ASSET,
        ], $this->release->requestedUrls);
        self::assertSame(['d2'], self::filesIn($this->dir.'/install/v9.9.9'), 'No temporary file is left.');
    }

    public function testInstalledBinaryIsNotDownloadedAgain(): void
    {
        $this->downloader($this->release->client())->download();

        $path = $this->downloader(new MockHttpClient([]))->download();

        self::assertSame($this->dir.'/install/v9.9.9/d2', $path);
    }

    public function testForceDownloadsAgain(): void
    {
        $this->downloader($this->release->client())->download();
        file_put_contents($this->dir.'/install/v9.9.9/d2', 'outdated');

        $path = $this->downloader($this->release->client())->download(force: true);

        self::assertSame(FakeD2Release::BINARY, file_get_contents($path));
    }

    public function testInvalidChecksumAbortsTheInstallation(): void
    {
        $downloader = $this->downloader($this->release->client(checksum: str_repeat('a', 64)));

        try {
            $downloader->download();
            self::fail('A ChecksumMismatchException was expected.');
        } catch (ChecksumMismatchException $e) {
            self::assertStringContainsString('Checksum mismatch for "'.FakeD2Release::ASSET.'": expected '.str_repeat('a', 64).', got '.hash('sha256', $this->release->archive), $e->getMessage());
            self::assertStringContainsString('nothing was installed', $e->getMessage());
        }

        self::assertFalse($downloader->isInstalled());
        self::assertSame([], self::filesIn($this->dir.'/install/v9.9.9'), 'The downloaded archive is removed.');
    }

    public function testMissingChecksumIsAnError(): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('No checksum is published for "'.FakeD2Release::ASSET.'"');

        $this->downloader($this->release->client(checksums: str_repeat('0', 64)."  other.tar.gz\n"))->download();
    }

    public function testHttpErrorIsAnError(): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('HTTP 404');

        $this->downloader($this->release->client(status: 404))->download();
    }

    public function testArchiveWithoutTheBinaryIsAnError(): void
    {
        $release = new FakeD2Release($this->dir, 'd2-v9.9.9/README.md');

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('d2-v9.9.9/bin/d2');

        $this->downloader($release->client())->download();
    }

    public function testUncreatableInstallDirectoryIsAnError(): void
    {
        file_put_contents($this->dir.'/install', 'not a directory');

        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Unable to create the directory "'.$this->dir.'/install/v9.9.9".');

        $this->downloader($this->release->client())->download();
    }

    public function testUnwritableInstallDirectoryIsAnError(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            // The read-only attribute set by chmod() does not prevent creating files in a directory.
            self::markTestSkipped('Directory permissions are not enforced on Windows.');
        }
        mkdir($this->dir.'/install/v9.9.9', 0o777, true);
        chmod($this->dir.'/install/v9.9.9', 0o555);
        if (is_writable($this->dir.'/install/v9.9.9')) {
            self::markTestSkipped('File permissions are not enforced for this user.');
        }

        try {
            $this->downloader($this->release->client())->download();
            self::fail('A DownloadException was expected.');
        } catch (DownloadException $e) {
            self::assertStringStartsWith('Unable to write "'.$this->dir.'/install/v9.9.9/.download-', $e->getMessage());
        } finally {
            chmod($this->dir.'/install/v9.9.9', 0o777);
        }

        self::assertSame(['https://example.com/releases/v9.9.9/SHA256SUMS'], $this->release->requestedUrls);
    }

    public function testBinaryThatCannotBeInstalledIsAnError(): void
    {
        // rename() cannot replace a non-empty directory.
        mkdir($this->dir.'/install/v9.9.9/d2', 0o777, true);
        touch($this->dir.'/install/v9.9.9/d2/file');

        try {
            $this->downloader($this->release->client())->download();
            self::fail('A DownloadException was expected.');
        } catch (DownloadException $e) {
            self::assertSame('Unable to install the d2 binary to "'.$this->dir.'/install/v9.9.9/d2".', $e->getMessage());
        }

        self::assertSame(['d2'], self::filesIn($this->dir.'/install/v9.9.9'), 'No temporary file is left.');
    }

    public function testChecksumsHttpErrorIsAnError(): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('Unable to download the d2 checksums from "https://example.com/releases/v9.9.9/SHA256SUMS": HTTP 500');

        $this->downloader(new MockHttpClient(new MockResponse('', ['http_code' => 500])))->download();
    }

    public function testArchiveTransportErrorIsAnError(): void
    {
        $client = new MockHttpClient([
            new MockResponse(hash('sha256', $this->release->archive).'  '.FakeD2Release::ASSET."\n"),
            new MockResponse('', ['error' => 'Connection reset']),
        ]);

        try {
            $this->downloader($client)->download();
            self::fail('A DownloadException was expected.');
        } catch (DownloadException $e) {
            self::assertSame('Unable to download "https://example.com/releases/v9.9.9/'.FakeD2Release::ASSET.'": Connection reset', $e->getMessage());
            self::assertInstanceOf(TransportExceptionInterface::class, $e->getPrevious());
        }

        self::assertSame([], self::filesIn($this->dir.'/install/v9.9.9'), 'The partial archive is removed.');
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function missingRequirementsProvider(): iterable
    {
        yield 'HTTP client' => [['symfony/http-client'], 'Downloading d2 requires symfony/http-client: run "composer require symfony/http-client", or install d2 yourself and set "d2.binary.path".'];
        yield 'one extension' => [['ext-zlib'], 'Downloading d2 requires ext-zlib: enable the zlib PHP extension, or install d2 yourself and set "d2.binary.path".'];
        yield 'everything' => [['symfony/http-client', 'ext-phar', 'ext-zlib'], 'Downloading d2 requires symfony/http-client, ext-phar, ext-zlib: run "composer require symfony/http-client" and enable the phar and zlib PHP extensions, or install d2 yourself and set "d2.binary.path".'];
    }

    /**
     * @param list<string> $missing
     */
    #[DataProvider('missingRequirementsProvider')]
    public function testMissingRequirementsAreReportedBeforeDownloading(array $missing, string $message): void
    {
        $downloader = new BinaryDownloader($this->dir.'/install', FakeD2Release::VERSION, $this->release->client(), new Platform('linux', 'amd64'), 'https://example.com/releases/', static fn (string $requirement): bool => !\in_array($requirement, $missing, true));

        try {
            $downloader->download();
            self::fail('A DownloadException was expected.');
        } catch (DownloadException $e) {
            self::assertSame($message, $e->getMessage());
        }

        self::assertSame([], $this->release->requestedUrls, 'Nothing is downloaded.');
        self::assertFalse($downloader->isInstalled());
    }

    public function testVersionIsNormalized(): void
    {
        $downloader = new BinaryDownloader($this->dir, '0.9.0', platform: new Platform('linux', 'amd64'));

        self::assertSame('v0.9.0', $downloader->getVersion());
        self::assertSame($this->dir.'/v0.9.0/d2', $downloader->getBinaryPath());
    }

    public function testInvalidVersionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BinaryDownloader($this->dir, 'latest');
    }

    private function downloader(MockHttpClient $client): BinaryDownloader
    {
        return new BinaryDownloader($this->dir.'/install', FakeD2Release::VERSION, $client, new Platform('linux', 'amd64'), 'https://example.com/releases/');
    }

    /**
     * @return list<string>
     */
    private static function filesIn(string $dir): array
    {
        return is_dir($dir) ? array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) : [];
    }
}
