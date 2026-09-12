<?php

declare(strict_types=1);

namespace Modules\Chascarrillo\Service;

use RuntimeException;

/** Filesystem operations confined to one canonical directory without following symlinks. */
final class SafePath
{
    public const NODE_MISSING = 'missing';
    public const NODE_FILE = 'file';
    public const NODE_DIRECTORY = 'directory';
    public const NODE_SYMLINK = 'symbolic_link';
    public const NODE_OTHER = 'other';

    public const RELEASE_FILE_MODE = 0644;
    public const RELEASE_DIRECTORY_MODE = 0755;

    private const TYPE_MASK = 0170000;
    private const TYPE_DIRECTORY = 0040000;
    private const TYPE_REGULAR = 0100000;
    private const TYPE_SYMLINK = 0120000;

    private string $root;

    public function __construct(string $root)
    {
        $real = realpath($root);
        if ($real === false) {
            throw new RuntimeException("Directorio autorizado no encontrado: {$root}");
        }
        $stat = @lstat($real);
        if ($stat === false || (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_DIRECTORY)) {
            throw new RuntimeException("La raíz autorizada no es un directorio: {$root}");
        }
        $this->root = rtrim($real, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function relativeFromAbsolute(string $path): string
    {
        $path = rtrim($path, '/');
        if ($path === $this->root) {
            return '';
        }
        if (!str_starts_with($path, $this->root . '/')) {
            throw new RuntimeException("Ruta fuera de la raíz autorizada: {$path}");
        }
        $relative = substr($path, strlen($this->root) + 1);
        $this->segments($relative);
        return $relative;
    }

    public function exists(string $relative): bool
    {
        return $this->resolve($relative, false) !== null;
    }

    public function nodeType(string $relative): string
    {
        $segments = $this->segments($relative);
        if ($segments === []) {
            return self::NODE_DIRECTORY;
        }

        $current = $this->root;
        $last = count($segments) - 1;
        foreach ($segments as $index => $segment) {
            $current .= '/' . $segment;
            $stat = @lstat($current);
            if ($stat === false) {
                return self::NODE_MISSING;
            }
            $type = $stat['mode'] & self::TYPE_MASK;
            if ($type === self::TYPE_SYMLINK) {
                return self::NODE_SYMLINK;
            }
            if ($index < $last && $type !== self::TYPE_DIRECTORY) {
                return self::NODE_OTHER;
            }
            $this->assertPhysicalContainment($current);
        }

        return match ($type) {
            self::TYPE_REGULAR => self::NODE_FILE,
            self::TYPE_DIRECTORY => self::NODE_DIRECTORY,
            default => self::NODE_OTHER,
        };
    }

    /** @return array<string,string> path => unexpected node type */
    public function unexpectedTreeNodes(string $relative): array
    {
        $type = $this->nodeType($relative);
        if ($type === self::NODE_MISSING) {
            return [];
        }
        if ($type !== self::NODE_DIRECTORY) {
            return [$relative => $type];
        }

        $unexpected = [];
        $this->collectUnexpectedTreeNodes($relative, $unexpected);
        ksort($unexpected, SORT_STRING);
        return $unexpected;
    }

    public function requireFile(string $relative): string
    {
        $path = $this->resolve($relative, true);
        $stat = $this->safeLstat($path);
        if (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_REGULAR) {
            throw new RuntimeException("La ruta no es un archivo regular: {$relative}");
        }
        return $path;
    }

    public function requireDirectory(string $relative): string
    {
        if ($relative === '') {
            return $this->root;
        }
        $path = $this->resolve($relative, true);
        $stat = $this->safeLstat($path);
        if (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_DIRECTORY) {
            throw new RuntimeException("La ruta no es un directorio: {$relative}");
        }
        return $path;
    }

    public function ensureDirectory(string $relative, ?int $mode = null): string
    {
        $this->assertPermissionMode($mode);
        $current = $this->root;
        foreach ($this->segments($relative) as $segment) {
            $current .= '/' . $segment;
            $stat = @lstat($current);
            $created = false;
            if ($stat === false) {
                if (!mkdir($current, $mode ?? self::RELEASE_DIRECTORY_MODE)) {
                    throw new RuntimeException("No se pudo crear el directorio seguro {$current}");
                }
                $created = true;
                $stat = $this->safeLstat($current);
            }
            $this->rejectSymlink($current, $stat);
            if (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_DIRECTORY) {
                throw new RuntimeException("Un componente de la ruta no es un directorio: {$current}");
            }
            $this->assertPhysicalContainment($current);
            if ($created && $mode !== null) {
                $this->applyMode($current, $mode, $relative);
            }
        }
        return $current;
    }

    public function hash(string $relative): string
    {
        $path = $this->requireFile($relative);
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new RuntimeException("No se pudo calcular la huella de {$relative}");
        }
        return $hash;
    }

    public function read(string $relative): string
    {
        $contents = file_get_contents($this->requireFile($relative));
        if ($contents === false) {
            throw new RuntimeException("No se pudo leer {$relative}");
        }
        return $contents;
    }

    public function atomicCopyFrom(
        self $source,
        string $sourceRelative,
        string $destinationRelative,
        ?int $fileMode = null,
        ?int $directoryMode = null
    ): void {
        $this->assertPermissionMode($fileMode);
        $this->assertPermissionMode($directoryMode);
        $sourceRelative = RelativePath::canonical($sourceRelative);
        $destinationRelative = RelativePath::canonical($destinationRelative);
        $sourcePath = $source->requireFile($sourceRelative);
        $directoryRelative = $this->parent($destinationRelative);
        $directory = $this->ensureDirectory($directoryRelative, $directoryMode);
        $destination = $this->pathForWrite($destinationRelative);
        $temporary = tempnam($directory, '.safe-copy-');
        if ($temporary === false) {
            throw new RuntimeException("No se pudo crear el temporal para {$destinationRelative}");
        }
        try {
            $this->assertTemporary($temporary, $directory);
            if (!copy($sourcePath, $temporary)) {
                throw new RuntimeException("No se pudo copiar {$destinationRelative}");
            }
            $this->assertTemporary($temporary, $directory);
            if ($fileMode !== null) {
                $this->applyMode($temporary, $fileMode, $destinationRelative);
                $this->assertTemporary($temporary, $directory);
            }
            $this->pathForWrite($destinationRelative);
            if (!rename($temporary, $destination)) {
                throw new RuntimeException("No se pudo instalar {$destinationRelative}");
            }
            $this->requireFile($destinationRelative);
        } finally {
            if (is_file($temporary) && !is_link($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function atomicWrite(
        string $relative,
        string $contents,
        ?int $fileMode = null,
        ?int $directoryMode = null
    ): void {
        $this->assertPermissionMode($fileMode);
        $this->assertPermissionMode($directoryMode);
        $relative = RelativePath::canonical($relative);
        $directory = $this->ensureDirectory($this->parent($relative), $directoryMode);
        $destination = $this->pathForWrite($relative);
        $temporary = tempnam($directory, '.safe-write-');
        if ($temporary === false) {
            throw new RuntimeException("No se pudo crear el temporal para {$relative}");
        }
        try {
            $this->assertTemporary($temporary, $directory);
            if (file_put_contents($temporary, $contents) === false) {
                throw new RuntimeException("No se pudo escribir el temporal para {$relative}");
            }
            $this->assertTemporary($temporary, $directory);
            if ($fileMode !== null) {
                $this->applyMode($temporary, $fileMode, $relative);
                $this->assertTemporary($temporary, $directory);
            }
            $this->pathForWrite($relative);
            if (!rename($temporary, $destination)) {
                throw new RuntimeException("No se pudo escribir {$relative}");
            }
            $this->requireFile($relative);
        } finally {
            if (is_file($temporary) && !is_link($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function unlinkFile(string $relative): void
    {
        $path = $this->requireFile($relative);
        $this->requireFile($relative);
        if (!unlink($path)) {
            throw new RuntimeException("No se pudo retirar {$relative}");
        }
    }

    public function removeTree(string $relative): int
    {
        if (!$this->exists($relative)) {
            return 0;
        }
        $this->requireDirectory($relative);
        $count = 0;
        $this->removeDirectory($relative, $count);
        return $count;
    }

    public function removeEmptyParents(string $relative, string $stop = ''): void
    {
        $relative = RelativePath::canonical($relative);
        if ($stop !== '') {
            $stop = RelativePath::canonical($stop);
        }
        while ($relative !== '' && $relative !== $stop) {
            if (!$this->exists($relative)) {
                return;
            }
            $directory = $this->requireDirectory($relative);
            if ($this->entries($relative) !== []) {
                return;
            }
            $this->requireDirectory($relative);
            if (!rmdir($directory)) {
                throw new RuntimeException("No se pudo retirar el directorio vacío {$relative}");
            }
            $relative = $this->parent($relative);
        }
    }

    /** @return list<string> */
    public function entries(string $relative): array
    {
        $directory = $this->requireDirectory($relative);
        $entries = scandir($directory);
        if ($entries === false) {
            throw new RuntimeException("No se pudo recorrer {$relative}");
        }
        return array_values(array_diff($entries, ['.', '..']));
    }

    public function isDirectory(string $relative): bool
    {
        $path = $this->resolve($relative, false);
        if ($path === null) {
            return false;
        }
        return (($this->safeLstat($path)['mode'] & self::TYPE_MASK) === self::TYPE_DIRECTORY);
    }

    public function isFile(string $relative): bool
    {
        $path = $this->resolve($relative, false);
        if ($path === null) {
            return false;
        }
        return (($this->safeLstat($path)['mode'] & self::TYPE_MASK) === self::TYPE_REGULAR);
    }

    /** @return list<string> */
    public function regularFiles(string $relative = ''): array
    {
        if ($relative !== '') {
            $this->requireDirectory($relative);
        }
        $files = [];
        $this->collectRegularFiles($relative, $files);
        sort($files, SORT_STRING);
        return $files;
    }

    /** @param list<string> $files */
    private function collectRegularFiles(string $relative, array &$files): void
    {
        foreach ($this->entries($relative) as $entry) {
            $child = $relative === '' ? $entry : $relative . '/' . $entry;
            if ($this->isDirectory($child)) {
                $this->collectRegularFiles($child, $files);
            } elseif ($this->isFile($child)) {
                $files[] = $child;
            } else {
                throw new RuntimeException("Tipo de archivo no permitido al recorrer {$child}");
            }
        }
    }

    /** @param array<string,string> $unexpected */
    private function collectUnexpectedTreeNodes(string $relative, array &$unexpected): void
    {
        foreach ($this->entries($relative) as $entry) {
            $child = $relative === '' ? $entry : $relative . '/' . $entry;
            $type = $this->nodeType($child);
            if ($type === self::NODE_DIRECTORY) {
                $this->collectUnexpectedTreeNodes($child, $unexpected);
            } elseif ($type !== self::NODE_FILE) {
                $unexpected[$child] = $type;
            }
        }
    }

    private function removeDirectory(string $relative, int &$count): void
    {
        foreach ($this->entries($relative) as $entry) {
            $child = $relative . '/' . $entry;
            $path = $this->resolve($child, true);
            $stat = $this->safeLstat($path);
            $type = $stat['mode'] & self::TYPE_MASK;
            if ($type === self::TYPE_DIRECTORY) {
                $this->removeDirectory($child, $count);
                continue;
            }
            if ($type !== self::TYPE_REGULAR) {
                throw new RuntimeException("Tipo de archivo no permitido al recorrer {$child}");
            }
            $this->unlinkFile($child);
            $count++;
        }
        $directory = $this->requireDirectory($relative);
        if (!rmdir($directory)) {
            throw new RuntimeException("No se pudo retirar el directorio {$relative}");
        }
    }

    private function assertPermissionMode(?int $mode): void
    {
        if ($mode !== null && ($mode < 0 || ($mode & ~0777) !== 0)) {
            throw new RuntimeException('Modo de permisos no válido');
        }
    }

    private function applyMode(string $path, int $mode, string $relative): void
    {
        if (!chmod($path, $mode)) {
            throw new RuntimeException("No se pudieron establecer permisos de {$relative}");
        }
        clearstatcache(true, $path);
        $stat = $this->safeLstat($path);
        if (($stat['mode'] & 0777) !== $mode) {
            throw new RuntimeException("No se pudieron verificar permisos de {$relative}");
        }
    }

    private function pathForWrite(string $relative): string
    {
        $segments = $this->segments($relative);
        if ($segments === []) {
            throw new RuntimeException('No se puede escribir sobre la raíz autorizada');
        }
        $parent = $this->parent($relative);
        $this->requireDirectory($parent);
        $path = $this->root . '/' . implode('/', $segments);
        $stat = @lstat($path);
        if ($stat !== false) {
            $this->rejectSymlink($path, $stat);
            $this->assertPhysicalContainment($path);
        }
        return $path;
    }

    private function resolve(string $relative, bool $required): ?string
    {
        $segments = $this->segments($relative);
        if ($segments === []) {
            return $this->root;
        }
        $current = $this->root;
        foreach ($segments as $index => $segment) {
            $current .= '/' . $segment;
            $stat = @lstat($current);
            if ($stat === false) {
                if ($required) {
                    throw new RuntimeException("Ruta segura no encontrada: {$relative}");
                }
                return null;
            }
            $this->rejectSymlink($current, $stat);
            if ($index < count($segments) - 1 && (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_DIRECTORY)) {
                throw new RuntimeException("Un componente de la ruta no es un directorio: {$current}");
            }
            $this->assertPhysicalContainment($current);
        }
        return $current;
    }

    /** @return list<string> */
    private function segments(string $relative): array
    {
        if ($relative === '') {
            return [];
        }
        return explode('/', RelativePath::canonical($relative));
    }

    private function parent(string $relative): string
    {
        $relative = RelativePath::canonical($relative);
        $parent = dirname($relative);
        return $parent === '.' ? '' : trim($parent, '/');
    }

    /** @param array<string|int,mixed> $stat */
    private function rejectSymlink(string $path, array $stat): void
    {
        if (($stat['mode'] & self::TYPE_MASK) === self::TYPE_SYMLINK) {
            throw new RuntimeException("Enlace simbólico no permitido: {$path}");
        }
    }

    /** @return array<string|int,mixed> */
    private function safeLstat(string $path): array
    {
        $stat = @lstat($path);
        if ($stat === false) {
            throw new RuntimeException("No se pudo inspeccionar de forma segura {$path}");
        }
        $this->rejectSymlink($path, $stat);
        return $stat;
    }

    private function assertPhysicalContainment(string $path): void
    {
        $real = realpath($path);
        if ($real === false || ($real !== $this->root && !str_starts_with($real, $this->root . '/'))) {
            throw new RuntimeException("Ruta fuera de la raíz autorizada: {$path}");
        }
    }

    private function assertTemporary(string $temporary, string $directory): void
    {
        $stat = $this->safeLstat($temporary);
        if (($stat['mode'] & self::TYPE_MASK) !== self::TYPE_REGULAR) {
            throw new RuntimeException("El temporal no es un archivo regular: {$temporary}");
        }
        $realDirectory = realpath(dirname($temporary));
        if ($realDirectory !== $directory) {
            throw new RuntimeException("El temporal quedó fuera del directorio autorizado: {$temporary}");
        }
    }
}
