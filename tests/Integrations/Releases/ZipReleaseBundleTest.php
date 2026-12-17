<?php

declare(strict_types=1);

namespace App\Tests\Integrations\Releases;

use App\Integrations\Releases\ZipReleaseBundle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ZipReleaseBundleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/aggregate-bundle-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/uploads', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testTheBundleIsUnpackedUnderTheUploadNamesWithItsBytesUnchanged(): void
    {
        $bundle = $this->bundle([
            'aggregate-2026.12.02.2.zip' => 'release zip bytes',
            'aggregate-release.json' => '{"version":"2026.12.02.2"}',
            'aggregate-release.json.sig' => 'c2lnbmF0dXJl',
        ]);
        $reader = new ZipReleaseBundle();

        self::assertTrue($reader->isBundle($bundle));
        $files = $reader->unpack($bundle, $this->directory.'/uploads');

        self::assertSame('aggregate-package.zip', basename($files['package']));
        self::assertSame($this->directory.'/uploads', dirname($files['package'], 2));
        self::assertSame(dirname($files['package']), dirname($files['manifest']));
        self::assertSame('release zip bytes', file_get_contents($files['package']));
        self::assertSame('{"version":"2026.12.02.2"}', file_get_contents($files['manifest']));
        self::assertSame('c2lnbmF0dXJl', file_get_contents($files['signature']));
    }

    public function testAReleaseZipOrAnyOtherFileIsNotABundle(): void
    {
        $release = $this->bundle(['aggregate-2026.12.02.2/bin/console' => '<?php']);
        file_put_contents($text = $this->directory.'/notes.txt', 'not a zip');
        $reader = new ZipReleaseBundle();

        self::assertFalse($reader->isBundle($release));
        self::assertFalse($reader->isBundle($text));
        self::assertFalse($reader->isBundle($this->directory.'/missing.zip'));
    }

    /** @param array<string, string> $entries */
    #[DataProvider('malformedBundles')]
    public function testAMalformedBundleIsRefusedAndLeavesNothingBehind(array $entries, string $message): void
    {
        $bundle = $this->bundle($entries);

        try {
            (new ZipReleaseBundle())->unpack($bundle, $this->directory.'/uploads');
            self::fail('The bundle was unpacked.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertSame(['.', '..'], scandir($this->directory.'/uploads'));
    }

    public static function malformedBundles(): iterable
    {
        $files = [
            'aggregate-2026.12.02.2.zip' => 'zip',
            'aggregate-release.json' => '{}',
            'aggregate-release.json.sig' => 'sig',
        ];
        yield 'missing signature' => [array_slice($files, 0, 2), 'It holds 2 entries.'];
        yield 'extra file' => [$files + ['install.php' => '<?php'], 'It holds 4 entries.'];
        yield 'file in a folder' => [
            ['../aggregate-2026.12.02.2.zip' => 'zip'] + array_slice($files, 1),
            'It holds another file.',
        ];
        yield 'two manifests' => [
            ['aggregate-release.json' => '{}', 'aggregate-release.json.sig' => 'sig', 'x/aggregate-release.json' => '{}'],
            'It holds another file.',
        ];
        yield 'empty signature' => [['aggregate-release.json.sig' => ''] + $files, 'empty or too large'];
        yield 'oversized signature' => [
            ['aggregate-release.json.sig' => str_repeat('a', 257)] + $files,
            'empty or too large',
        ];
    }

    /** @param array<string, string> $entries */
    private function bundle(array $entries): string
    {
        $path = $this->directory.'/bundle-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL));
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }
}
