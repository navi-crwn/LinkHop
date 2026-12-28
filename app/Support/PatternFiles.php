<?php

namespace App\Support;

use DeviceDetector\Cache\CacheInterface;

/**
 * The pattern lists of device-detector, kept as PHP files that opcache holds in memory. Without this the library reads
 * its YAML files again on every request: 150 ms for a redirect that only needs to know "phone or computer". The names it
 * asks for carry its version, so an update of the library writes new files.
 */
final class PatternFiles implements CacheInterface
{
    private static array $lists = [];

    public function __construct(private readonly ?string $folder = null) {}

    public function fetch(string $id)
    {
        if (! isset(self::$lists[$id])) {
            try {
                $list = is_file($file = $this->file($id)) ? include $file : false;
            } catch (\Throwable) {
                $list = false;
            }
            if ($list === false) {
                return false;
            }
            self::$lists[$id] = $list;
        }

        return self::$lists[$id];
    }

    public function contains(string $id): bool
    {
        return $this->fetch($id) !== false;
    }

    /** A folder that cannot be written costs only the speed. Written beside it and moved, so nobody reads half a file. */
    public function save(string $id, $data, int $lifeTime = 0): bool
    {
        self::$lists[$id] = $data;
        $file = $this->file($id);
        @mkdir(dirname($file), 0755, true);
        $new = @tempnam(dirname($file), 'new');
        if ($new === false || dirname($new) !== dirname($file)) { // tempnam falls back to the system's folder
            $new && @unlink($new);

            return false;
        }

        return @file_put_contents($new, '<?php return '.var_export($data, true).';') && @chmod($new, 0644) && @rename($new, $file);
    }

    public function delete(string $id): bool
    {
        unset(self::$lists[$id]);

        return ! is_file($this->file($id)) || @unlink($this->file($id));
    }

    public function flushAll(): bool
    {
        self::$lists = [];

        return array_filter(glob($this->file('*')) ?: [], fn (string $file) => ! @unlink($file)) === [];
    }

    private function file(string $id): string
    {
        return ($this->folder ?? storage_path('framework/cache/patterns')).'/'.$id.'.php';
    }
}
