<?php

declare(strict_types=1);

namespace App\Integrations\Releases;

use App\Entities\Release\ReleaseBundle;
use App\Service\ReleaseMetadata;

/**
 * Reads the update bundle scripts/build-update-bundle.py writes. Unpacking
 * copies the three entries out under fixed names, with size limits and without
 * inflating or running anything; ReleasePackageVerifier then checks them.
 */
final class ZipReleaseBundle implements ReleaseBundle
{
    private const MANIFEST = 'aggregate-release.json';
    private const SIGNATURE = 'aggregate-release.json.sig';
    private const PACKAGE = '/^aggregate-[0-9][0-9.]{0,40}\.zip$/D';
    private const NAMES = [
        'package' => 'aggregate-package.zip',
        'manifest' => self::MANIFEST,
        'signature' => self::SIGNATURE,
    ];
    private const LIMITS = [
        'package' => 536870912,
        'manifest' => ReleaseMetadata::MAX_BYTES,
        'signature' => 256,
    ];
    private const UNPACK_FAILED = 'The update bundle could not be unpacked. Check free disk space.';

    public function isBundle(string $path): bool
    {
        if (!class_exists(\ZipArchive::class) || !is_file($path) || !is_readable($path)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            // A release ZIP never holds the manifest or its signature.
            return $zip->locateName(self::MANIFEST) !== false
                || $zip->locateName(self::SIGNATURE) !== false;
        } finally {
            $zip->close();
        }
    }

    public function unpack(string $bundle, string $parent): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Opening an update bundle needs the PHP zip extension.');
        }
        $zip = new \ZipArchive();
        $flags = \ZipArchive::RDONLY | \ZipArchive::CHECKCONS;
        if (!is_file($bundle) || $zip->open($bundle, $flags) !== true) {
            throw new \RuntimeException('The update bundle is not a readable ZIP archive.');
        }
        try {
            $entries = $this->entries($zip);
            $directory = rtrim($parent, '/').'/'.bin2hex(random_bytes(8));
            if (!@mkdir($directory, 0775) && !is_dir($directory)) {
                throw new \RuntimeException(self::UNPACK_FAILED);
            }
            $paths = [];
            try {
                foreach (self::NAMES as $role => $name) {
                    $paths[$role] = $directory.'/'.$name;
                    $this->copy($zip, $entries[$role], $paths[$role]);
                }
            } catch (\Throwable $e) {
                array_map(static fn (string $path): bool => @unlink($path), $paths);
                @rmdir($directory);

                throw $e;
            }

            return $paths;
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, array{index: int, size: int}> Each entry by role */
    private function entries(\ZipArchive $zip): array
    {
        if ($zip->numFiles !== 3) {
            throw new \RuntimeException($this->notABundle('It holds '.$zip->numFiles.' entries.'));
        }
        $entries = [];
        for ($index = 0; $index < 3; ++$index) {
            $entry = $zip->statIndex($index);
            if ($entry === false) {
                throw new \RuntimeException('The update bundle contains an unreadable entry.');
            }
            $role = match (true) {
                $entry['name'] === self::MANIFEST => 'manifest',
                $entry['name'] === self::SIGNATURE => 'signature',
                preg_match(self::PACKAGE, $entry['name']) === 1 => 'package',
                default => throw new \RuntimeException($this->notABundle('It holds another file.')),
            };
            if (isset($entries[$role])) {
                throw new \RuntimeException($this->notABundle('It holds two '.$role.' files.'));
            }
            if ($entry['size'] < 1 || $entry['size'] > self::LIMITS[$role]) {
                $problem = 'The '.$role.' in the update bundle is empty or too large.';
                throw new \RuntimeException($problem);
            }
            $entries[$role] = ['index' => $index, 'size' => $entry['size']];
        }

        return $entries;
    }

    /** @param array{index: int, size: int} $entry */
    private function copy(\ZipArchive $zip, array $entry, string $target): void
    {
        $source = $zip->getStreamIndex($entry['index']);
        $sink = $source === false ? false : @fopen($target, 'xb');
        if ($source === false || $sink === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            throw new \RuntimeException(self::UNPACK_FAILED);
        }
        // One byte past the recorded size shows an entry that is longer than it says.
        $copied = @stream_copy_to_stream($source, $sink, $entry['size'] + 1);
        fclose($sink);
        fclose($source);
        if ($copied !== $entry['size']) {
            throw new \RuntimeException('The update bundle is damaged: an entry has a wrong size.');
        }
    }

    private function notABundle(string $problem): string
    {
        return 'This is not an update bundle from the release page. '.$problem
            .' A bundle holds only the release ZIP, aggregate-release.json'
            .' and aggregate-release.json.sig.';
    }
}
