<?php

namespace DreamFactory\Core\File\Components;

use DreamFactory\Core\Utility\ScriptingSetting;

/**
 * Placement rules for local file storage.
 *
 * - A local file service root folder may not live inside the application's own code
 *   directories (the install directory itself, vendor, config, app, bootstrap, routes, ...).
 *   The storage folder and the public folder remain available.
 * - Files that the web server treats as programs or as per-directory server settings
 *   (PHP scripts, .htaccess, .user.ini, web.config, ...) are not written into the public
 *   folder, which the web server serves directly.
 *
 * - While all scripting is disabled for this instance (DF_SCRIPTING_DISABLE=all), a root
 *   folder must be inside the storage folder, and DF_FILE_ALLOW_APPLICATION_DIRECTORIES
 *   does not apply.
 *
 * All decisions use resolved paths, so symbolic links and "." / ".." segments are followed
 * to where the data would actually land.
 */
class LocalPathRules
{
    /** File name extensions handled as programs by common PHP web server setups. */
    const SCRIPT_EXTENSION_PATTERN = '/^(php[0-9]?|phtml?|pht|phar|phps|pgif)$/';

    /** Per-directory web server settings files. */
    const SERVER_SETTING_FILES = ['.htaccess', '.htpasswd', '.user.ini', 'web.config'];

    /**
     * Storage folders the framework itself writes and reads (cache, views, sessions, ...).
     * The logs and wsdl folders stay available: installs include a "logs" service rooted
     * there, and SOAP services read WSDL documents that admins may upload to storage/wsdl.
     */
    const RESERVED_STORAGE_FOLDERS = ['framework', 'databases', 'scripting', 'bootstrap'];

    /** @var array|null Test override: ['base' => ..., 'public' => ..., 'storage' => [...]] */
    protected static $paths = null;

    /**
     * Override the application directories (used by tests).
     *
     * @param array|null $paths ['base' => string, 'public' => string, 'storage' => string[]]
     */
    public static function setApplicationPaths(?array $paths): void
    {
        static::$paths = $paths;
    }

    /**
     * True when a file with this name may not be placed in the public folder.
     * Every extension of a multi-extension name counts (a.php.txt, a.txt.php).
     */
    public static function isServerFileName(string $name): bool
    {
        $base = basename(str_replace('\\', '/', $name));
        if (str_contains($base, "\0")) {
            return true;
        }
        // Alternate data stream suffixes and trailing dots/spaces are dropped by some file systems.
        $base = preg_replace('/::\$data$/i', '', $base);
        $base = strtolower(rtrim($base, " .\t\r\n"));
        if ('' === $base) {
            return false;
        }
        if (in_array($base, static::SERVER_SETTING_FILES, true)) {
            return true;
        }
        $parts = explode('.', $base);
        array_shift($parts); // the part before the first dot is the name itself
        foreach ($parts as $extension) {
            if (preg_match(static::SCRIPT_EXTENSION_PATTERN, trim($extension))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reason a root folder cannot be used for a local file service, or null when it can.
     */
    public static function rootFolderRestriction(string $root): ?string
    {
        if (static::allowApplicationDirectories() && !ScriptingSetting::allDisabled()) {
            return null;
        }
        $paths = static::applicationPaths();
        $resolved = static::resolve($root);
        foreach ($paths['storage'] as $storage) {
            if (!$storage) {
                continue;
            }
            $storage = static::resolve($storage);
            if (!static::isWithin($resolved, $storage)) {
                continue;
            }
            if (static::isSamePath($resolved, $storage)) {
                return 'The root folder may not be the storage folder ' . $storage .
                    ' itself; use a folder inside it, such as ' . $storage . '/app.';
            }
            foreach (static::RESERVED_STORAGE_FOLDERS as $reserved) {
                if (static::isWithin($resolved, $storage . '/' . $reserved)) {
                    return 'The root folder may not be inside ' . $storage . '/' . $reserved .
                        ', which the application uses for its own files.';
                }
            }

            return null;
        }
        $base = static::resolve($paths['base']);
        if (!static::isWithin($resolved, $base)) {
            // A folder above the application directory or the storage folder would include them.
            foreach (array_merge([$base], $paths['storage']) as $inside) {
                if ($inside && static::isWithin($inside = static::resolve($inside), $resolved)) {
                    return 'The root folder may not contain the application directory or storage folder ' .
                        $inside . '.';
                }
            }

            return null;
        }
        if ($paths['public'] && static::isWithin($resolved, static::resolve($paths['public']))) {
            return null;
        }

        return 'The root folder may not be inside the application directory ' . $base .
            ', except under ' . static::resolve($paths['storage'][0] ?? $base . '/storage') .
            ' or ' . static::resolve($paths['public']) . '.';
    }

    /**
     * While all scripting is disabled for this instance, refuses a root folder outside the
     * storage folder.
     *
     * @throws \DreamFactory\Core\Exceptions\ServiceUnavailableException
     */
    public static function checkRootFolderAvailable(string $root): void
    {
        if (!ScriptingSetting::allDisabled()) {
            return;
        }
        $resolved = static::resolve($root);
        $storage = array_values(array_filter(static::applicationPaths()['storage']));
        foreach ($storage as $folder) {
            if (static::isWithin($resolved, static::resolve($folder))) {
                return;
            }
        }
        $storage = static::resolve($storage[0] ?? static::applicationPaths()['base'] . '/storage');
        ScriptingSetting::check(
            'A local file service root folder outside the storage folder',
            'Use a folder inside ' . $storage . ', such as ' . $storage . '/app.'
        );
    }

    /**
     * Reason a file cannot be written to this full path, or null when it can.
     */
    public static function fileTargetRestriction(string $fullPath): ?string
    {
        $resolved = static::resolve($fullPath);
        if (is_link($fullPath) && false !== ($target = readlink($fullPath))) {
            // A link that points to a file not created yet is written through as well.
            $absolute = str_starts_with($target, '/') || str_starts_with($target, '\\') ||
                static::hasDriveLetter($target);
            $resolved = static::resolve($absolute ? $target : dirname($fullPath) . '/' . $target);
        }
        // A link with an ordinary name may point to a file with a server file name.
        if (!static::isServerFileName($fullPath) && !static::isServerFileName($resolved)) {
            return null;
        }
        foreach (static::webFolders() as $web) {
            if (static::isWithin($resolved, $web)) {
                return 'Files named \'' . basename($fullPath) . '\' cannot be stored in the public web folder.';
            }
        }

        return null;
    }

    /**
     * The public folder plus the folders that links directly inside it point to
     * (for example public/storage from "php artisan storage:link").
     */
    protected static function webFolders(): array
    {
        $public = static::applicationPaths()['public'];
        if (empty($public)) {
            return [];
        }
        $folders = [static::resolve($public)];
        foreach ((array)@scandir($public) as $entry) {
            if ('.' === $entry || '..' === $entry || !is_string($entry)) {
                continue;
            }
            $path = rtrim($public, '/') . '/' . $entry;
            if (is_link($path) && is_dir($path) && false !== ($real = realpath($path))) {
                $folders[] = static::resolve($real);
            }
        }

        return array_values(array_unique($folders));
    }

    /**
     * Reason the files below $srcDir cannot be copied into $destDir, or null when they can.
     * Each file is checked at the place it would be copied to; links are followed the same
     * way the copy follows them.
     */
    public static function folderCopyRestriction(string $srcDir, string $destDir): ?string
    {
        if (!is_dir($srcDir)) {
            return null;
        }
        $srcDir = rtrim($srcDir, '/\\');
        $destDir = rtrim($destDir, '/\\');
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $srcDir,
                \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS
            )
        );
        foreach ($items as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $relative = substr($item->getPathname(), strlen($srcDir));
            if (static::isServerFileName($item->getFilename()) &&
                null !== $reason = static::fileTargetRestriction($destDir . $relative)) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * Resolve a path to where it points on disk: the deepest existing ancestor is resolved
     * with realpath() (following symbolic links), the rest is normalized lexically.
     */
    public static function resolve(string $path): string
    {
        $path = static::normalize($path);
        $pending = [];
        $current = $path;
        while ('' !== $current && '/' !== $current) {
            $real = @realpath($current);
            if (false !== $real) {
                return static::normalize($real . ($pending ? '/' . implode('/', array_reverse($pending)) : ''));
            }
            $pending[] = basename($current);
            $parent = dirname($current);
            // dirname() of a Windows drive root ("C:/") returns it unchanged.
            if ('.' === $parent || $parent === $current) {
                break;
            }
            $current = $parent;
        }

        return $path;
    }

    public static function isWithin(string $path, string $dir): bool
    {
        $path = rtrim($path, '/');
        $dir = rtrim($dir, '/');
        if ('' === $dir) {
            return true;
        }
        // Windows paths (drive letters) compare without regard to case.
        if (static::hasDriveLetter($path) || static::hasDriveLetter($dir)) {
            $path = strtolower($path);
            $dir = strtolower($dir);
        }

        return $path === $dir || str_starts_with($path, $dir . '/');
    }

    public static function isSamePath(string $path, string $other): bool
    {
        return static::isWithin($path, $other) && static::isWithin($other, $path);
    }

    protected static function hasDriveLetter(string $path): bool
    {
        return 1 === preg_match('/^[A-Za-z]:/', $path);
    }

    protected static function normalize(string $path): string
    {
        $absolute = str_starts_with($path, '/') || str_starts_with($path, '\\');
        $stack = [];
        foreach (preg_split('#[/\\\\]+#', $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                array_pop($stack);
                continue;
            }
            $stack[] = $segment;
        }

        return ($absolute ? '/' : '') . implode('/', $stack);
    }

    protected static function applicationPaths(): array
    {
        if (null !== static::$paths) {
            return static::$paths + ['storage' => [], 'public' => null, 'base' => '/'];
        }
        $storage = [storage_path()];
        if (($configured = config('df.storage_path')) && is_string($configured)) {
            $storage[] = $configured;
        }

        return ['base' => base_path(), 'public' => public_path(), 'storage' => $storage];
    }

    protected static function allowApplicationDirectories(): bool
    {
        if (null !== static::$paths) {
            return (bool)(static::$paths['allow_application_directories'] ?? false);
        }

        return filter_var(config('df.file_allow_application_directories', false), FILTER_VALIDATE_BOOLEAN);
    }
}
