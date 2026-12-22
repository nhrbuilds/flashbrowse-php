<?php

declare(strict_types=1);

namespace Nhrbuilds\Flashbrowse\Internal;

/**
 * This host, in the pin's vocabulary.
 *
 * The values are read once into strings so a test can override them through
 * FLASHBROWSE_PHP_PLATFORM (os/arch) and exercise the macOS and Windows paths
 * on a Linux box. Nothing else in the package reads PHP_OS_FAMILY directly.
 */
final class Platform
{
    /** @var array{os: string, arch: string} */
    private static array $host = ['os' => '', 'arch' => ''];

    /** @var array{state: string, version: string|null}|null */
    private static ?array $glibc = null;

    /**
     * The operating system, as the pin names it: linux, macos, or windows.
     */
    public static function os(): string
    {
        self::detect();

        return self::$host['os'];
    }

    /**
     * The machine, as the pin names it: x86_64 or aarch64.
     */
    public static function arch(): string
    {
        self::detect();

        return self::$host['arch'];
    }

    /**
     * Puts a platform in place, for a test that cannot run on it.
     */
    public static function override(?string $os, ?string $arch): void
    {
        if ($arch !== null) {
            self::$host['arch'] = self::normalizeArch($arch);
        }
        if ($os !== null) {
            self::$host['os'] = self::normalizeOs($os);
        }
    }

    /**
     * Puts a C library probe answer in place, for a test that cannot run on
     * that host.
     *
     * @param array{state: string, version: string|null}|null $probe
     */
    public static function overrideGlibc(?array $probe): void
    {
        self::$glibc = $probe;
    }

    /**
     * Forgets any override, so detection runs again.
     */
    public static function reset(): void
    {
        self::$host = ['os' => '', 'arch' => ''];
        self::$glibc = null;
    }

    /**
     * What the pinned archive calls its executable.
     */
    public static function executableName(string $os): string
    {
        return $os === 'windows' ? 'flashbrowse.exe' : 'flashbrowse';
    }

    /**
     * The environment variable a JavaScript wrapper would use, refused on PATH.
     *
     * @return list<string>
     */
    public static function pathNames(string $os): array
    {
        return $os === 'windows'
            ? ['flashbrowse.exe', 'flashbrowse.bat', 'flashbrowse']
            : ['flashbrowse'];
    }

    /** The host has glibc, and the probe read its version. */
    public const GLIBC_PRESENT = 'present';

    /** The host's C library is demonstrably not glibc. */
    public const GLIBC_ABSENT = 'absent';

    /** No probe could say which C library the host has. */
    public const GLIBC_UNKNOWN = 'unknown';

    /**
     * What this host's C library is, and its version when it answered.
     *
     * `glibc` answers a version or nothing at all, which is two different
     * facts: a host with a PATH that holds no `ldd` still has a C library,
     * and reporting it as having none refuses an archive the host can run.
     * Only a host that is positively not glibc (a musl host, or one with no C
     * library file at all) is absent; a host nothing could read is unknown,
     * and the caller must not treat that as absence.
     *
     * @return array{state: string, version: string|null}
     */
    public static function glibcProbe(): array
    {
        if (self::$glibc !== null) {
            return self::$glibc;
        }
        if (self::os() !== 'linux') {
            return ['state' => self::GLIBC_ABSENT, 'version' => null];
        }
        foreach ([['ldd', '--version'], ['/usr/bin/ldd', '--version'], ['/bin/ldd', '--version']] as $argv) {
            $detected = self::glibcFromLdd($argv);
            if ($detected !== null) {
                return ['state' => self::GLIBC_PRESENT, 'version' => $detected];
            }
        }
        $library = self::glibcFromLibrary();
        if ($library['version'] !== null) {
            return ['state' => self::GLIBC_PRESENT, 'version' => $library['version']];
        }
        if ($library['found']) {
            return ['state' => self::GLIBC_UNKNOWN, 'version' => null];
        }
        if (self::hasMuslInterpreter()) {
            return ['state' => self::GLIBC_ABSENT, 'version' => null];
        }

        return ['state' => self::GLIBC_UNKNOWN, 'version' => null];
    }

    /**
     * The host glibc, as "2.39", or null when it has none or could not be read.
     *
     * `glibcProbe` is what a caller that decides anything must ask: this only
     * says what the version is.
     */
    public static function glibc(): ?string
    {
        return self::glibcProbe()['version'];
    }

    /**
     * The version `ldd --version` reports, or null when it cannot run.
     *
     * @param list<string> $argv
     */
    private static function glibcFromLdd(array $argv): ?string
    {
        $output = Exec::output($argv, 2.0);
        if ($output === null || $output === '') {
            return null;
        }
        $firstLine = strtok($output, "\n");
        if ($firstLine === false) {
            return null;
        }
        $fields = preg_split('/\s+/', trim($firstLine)) ?: [];
        if ($fields === []) {
            return null;
        }
        $candidate = (string) end($fields);

        return self::looksLikeVersion($candidate) ? $candidate : null;
    }

    /**
     * The version the C library reports about itself, read from the library
     * file, for a host whose PATH reaches no `ldd`.
     *
     * `found` says a library file was there at all, so a readable file with no
     * version in it is not mistaken for a host with no C library.
     *
     * @return array{found: bool, version: string|null}
     */
    private static function glibcFromLibrary(): array
    {
        $multiarch = match (self::arch()) {
            'x86_64' => 'x86_64-linux-gnu',
            'aarch64' => 'aarch64-linux-gnu',
            default => null,
        };
        $candidates = array_merge(
            $multiarch === null ? [] : ['/lib/' . $multiarch . '/libc.so.6', '/usr/lib/' . $multiarch . '/libc.so.6'],
            ['/lib64/libc.so.6', '/lib/libc.so.6'],
        );
        foreach ($candidates as $path) {
            $contents = @file_get_contents($path, false, null, 0, 1048576);
            if (!is_string($contents) || $contents === '') {
                continue;
            }
            if (preg_match('/release version (\d+\.\d+)/', $contents, $matches) === 1) {
                return ['found' => true, 'version' => $matches[1]];
            }

            return ['found' => true, 'version' => null];
        }

        return ['found' => false, 'version' => null];
    }

    /**
     * Whether this host's C library is musl, which is the one answer that is
     * absence rather than a probe that could not run.
     */
    private static function hasMuslInterpreter(): bool
    {
        foreach (['/lib', '/lib64', '/usr/lib'] as $directory) {
            $matches = glob($directory . '/ld-musl-*.so.1') ?: [];
            if ($matches !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compares two dotted versions as (major * 1000 + minor).
     *
     * @return int|null Null when a value is not a dotted numeric version.
     */
    public static function versionValue(string $version): ?int
    {
        if (!self::looksLikeVersion($version)) {
            return null;
        }
        $parts = explode('.', $version);
        $minor = $parts[1] ?? '0';

        return ((int) $parts[0]) * 1000 + (int) $minor;
    }

    private static function looksLikeVersion(string $token): bool
    {
        $digits = 0;
        $dots = 0;
        foreach (str_split($token) as $character) {
            if ($character >= '0' && $character <= '9') {
                $digits++;
            } elseif ($character === '.') {
                $dots++;
            } else {
                return false;
            }
        }

        return $digits > 0 && $dots > 0;
    }

    private static function detect(): void
    {
        if (self::$host['os'] !== '' && self::$host['arch'] !== '') {
            return;
        }
        if (self::$host['os'] === '') {
            $override = getenv('FLASHBROWSE_PHP_PLATFORM');
            $declared = $override !== false && str_contains($override, '/')
                ? explode('/', $override, 2)
                : [PHP_OS_FAMILY, php_uname('m') ?: 'unknown'];
            self::$host['os'] = self::normalizeOs((string) $declared[0]);
            self::$host['arch'] = self::normalizeArch((string) ($declared[1] ?? 'unknown'));
        }
    }

    private static function normalizeOs(string $name): string
    {
        $lower = strtolower($name);
        if (str_starts_with($lower, 'linux')) {
            return 'linux';
        }
        if (str_starts_with($lower, 'darwin') || str_starts_with($lower, 'mac')) {
            return 'macos';
        }
        if (str_starts_with($lower, 'win') || str_starts_with($lower, 'cygwin') || str_starts_with($lower, 'msys')) {
            return 'windows';
        }

        return $lower;
    }

    private static function normalizeArch(string $name): string
    {
        return match (strtolower($name)) {
            'amd64', 'x86_64', 'x64' => 'x86_64',
            'arm64', 'aarch64' => 'aarch64',
            default => strtolower($name),
        };
    }
}
