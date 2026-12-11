<?php

namespace App\Support\Imports;

use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyFactoryInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\FileBasedStrategy;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\InMemoryStrategy;

/**
 * Chooses how openspout keeps an XLSX file's shared strings.
 *
 * openspout's own factory assumes 12 KB per string, so on a 128 MB host any file with
 * more than ~10k distinct strings falls back to its file-based cache. That cache thrashes
 * when cells refer back to early strings (e.g. a repeating city name): a 100k-row file
 * took over five minutes in the Phase 4 benchmark. Here the estimate comes from the real
 * uncompressed size of sharedStrings.xml (plus PHP's per-string overhead), and memory is
 * used only when it needs at most half of the memory limit.
 */
final readonly class SharedStringsCacheFactory implements CachingStrategyFactoryInterface
{
    private const PER_STRING_OVERHEAD_BYTES = 64;

    private const FILE_CACHE_STRINGS_PER_FILE = 10000;

    public function __construct(private int $sharedStringsXmlBytes, private int $memoryLimitBytes) {}

    public static function forFile(string $path): self
    {
        $bytes = 0;
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::RDONLY) === true) {
            $stat = $zip->statName('xl/sharedStrings.xml');
            $bytes = $stat === false ? 0 : (int) $stat['size'];
            $zip->close();
        }

        return new self($bytes, self::memoryLimitBytes());
    }

    public function createBestCachingStrategy(?int $sharedStringsUniqueCount, string $tempFolder): CachingStrategyInterface
    {
        if ($sharedStringsUniqueCount !== null) {
            $needed = $this->sharedStringsXmlBytes + $sharedStringsUniqueCount * self::PER_STRING_OVERHEAD_BYTES;

            if ($this->memoryLimitBytes < 0 || $needed < intdiv($this->memoryLimitBytes, 2)) {
                return new InMemoryStrategy($sharedStringsUniqueCount);
            }
        }

        return new FileBasedStrategy($tempFolder, self::FILE_CACHE_STRINGS_PER_FILE);
    }

    private static function memoryLimitBytes(): int
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return -1;
        }

        $value = (int) $limit;

        return match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
