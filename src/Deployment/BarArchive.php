<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Deployment;

/**
 * Packs files into a flat zip archive, the `.bar` format Flowable unpacks
 * into one process deployment.
 *
 * Flat matters: the engine addresses deployment resources by file name, so a
 * directory prefix would break a `flowable:formKey` lookup.
 */
final class BarArchive
{
    /**
     * Archive file name for a deployment name, which may be free text: every
     * run of characters outside `[A-Za-z0-9._-]` becomes `-`; always ends in
     * `.bar`.
     */
    public static function fileName(string $deploymentName): string
    {
        $stem = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $deploymentName), '-.');

        return ('' !== $stem ? $stem : 'bundle') . '.bar';
    }

    /**
     * @param array<string, string> $files file name => content
     *
     * @throws \RuntimeException without ext-zip or when the archive cannot be written
     */
    public static function pack(array $files): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Building a deployment archive needs the PHP zip extension (ext-zip).');
        }

        $path = tempnam(sys_get_temp_dir(), 'flowable-bar-');
        if (false === $path) {
            throw new \RuntimeException('Cannot create a temporary file for the deployment archive.');
        }

        try {
            $zip = new \ZipArchive();
            if (true !== $zip->open($path, \ZipArchive::OVERWRITE)) {
                throw new \RuntimeException('Cannot open the deployment archive for writing.');
            }
            foreach ($files as $name => $content) {
                if (!$zip->addFromString($name, $content)) {
                    throw new \RuntimeException(sprintf('Cannot add %s to the deployment archive.', $name));
                }
            }
            if (!$zip->close()) {
                throw new \RuntimeException('Cannot write the deployment archive.');
            }

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
