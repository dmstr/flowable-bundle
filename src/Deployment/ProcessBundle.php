<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Deployment;

use Dmstr\Flowable\Migration\ModelVersionLock;

/**
 * One process bundle on disk: the model files of one deployment, grouped by
 * the engine repository that has to receive them.
 *
 * The engine keeps three separate repositories:
 *
 *  1. {@see bpmnFiles()}: BPMN and form schemas, deployed as ONE flat `.bar`.
 *     One deployment, because a form schema only resolves from the
 *     deployment its BPMN lives in.
 *  2. {@see dmnFiles()}: a `.dmn` inside the `.bar` reaches the process
 *     repository only, never the DMN engine, so business rule tasks would fail
 *     at runtime. Each goes to the DMN repository on its own.
 *  3. {@see eventFiles()}: the event registry rejects archives ("File must be
 *     of type .event, .channel"), so each goes on its own as well.
 *
 * Both layouts are read: a directory split into `bpmn/`, `dmn/` and
 * `event-registry/`, and a flat one (e.g. a Kubernetes ConfigMap mount).
 *
 * Besides the files on disk a bundle may carry generated resources
 * ({@see withGeneratedResource()}): content built at deploy time and never
 * committed. They travel in the `.bar` and count towards the
 * {@see marker()}, so changed generated content is a changed bundle.
 *
 * A version file ({@see ModelVersionLock::FILE}) in the bundle root travels
 * in the `.bar` as well and counts towards the marker, so every deployment
 * carries the model version of its definitions.
 */
final class ProcessBundle
{
    /** Prefix of the checksum marker; see {@see marker()}. */
    public const string MARKER_PREFIX = 'sha256:';

    /**
     * @param list<string>          $bpmnFiles
     * @param list<string>          $dmnFiles
     * @param list<string>          $eventFiles
     * @param array<string, string> $generatedResources file name => content
     */
    private function __construct(
        public readonly string $directory,
        public readonly string $name,
        private readonly array $bpmnFiles,
        private readonly array $dmnFiles,
        private readonly array $eventFiles,
        private readonly array $generatedResources = [],
        private readonly ?string $versionFile = null,
    ) {
    }

    /**
     * @param ?string $name deployment name; the directory name when empty
     *
     * @throws \RuntimeException when the directory does not exist or holds no
     *                           deployable model: a silent "deployed nothing"
     *                           must not pass as success in a deployment job
     */
    public static function fromDirectory(string $directory, ?string $name = null): self
    {
        $path = realpath(rtrim($directory, '/'));
        if (false === $path || !is_dir($path)) {
            throw new \RuntimeException(sprintf('Not a directory: %s', $directory));
        }

        $bpmnDirectory = self::subdirectory($path, 'bpmn');
        $eventDirectory = self::subdirectory($path, 'event-registry');

        $bundle = new self(
            $path,
            null !== $name && '' !== trim($name) ? trim($name) : basename($path),
            array_merge(self::matching($bpmnDirectory, '*.bpmn20.xml'), self::matching($bpmnDirectory, '*.schema.json')),
            self::matching(self::subdirectory($path, 'dmn'), '*.dmn'),
            array_merge(self::matching($eventDirectory, '*.event'), self::matching($eventDirectory, '*.channel')),
            [],
            is_file($path . '/' . ModelVersionLock::FILE) ? $path . '/' . ModelVersionLock::FILE : null,
        );

        if ([] === $bundle->files()) {
            throw new \RuntimeException(sprintf(
                'No deployable models in %s (looked for *.bpmn20.xml, *.schema.json, *.dmn, *.event, *.channel, flat or in bpmn/, dmn/, event-registry/).',
                $path,
            ));
        }

        return $bundle;
    }

    /** @return list<string> */
    public function bpmnFiles(): array
    {
        return $this->bpmnFiles;
    }

    /** @return list<string> */
    public function dmnFiles(): array
    {
        return $this->dmnFiles;
    }

    /** @return list<string> */
    public function eventFiles(): array
    {
        return $this->eventFiles;
    }

    /** All model files, in deployment order. @return list<string> */
    public function files(): array
    {
        return array_merge($this->bpmnFiles, $this->dmnFiles, $this->eventFiles);
    }

    /**
     * The same bundle plus one resource built at deploy time. It lands in the
     * `.bar`, so the bundle needs BPMN to carry it, and it must not shadow
     * another resource, because the engine addresses resources by file name.
     *
     * A model file is no generated resource: the engine would deploy it,
     * but it has no fingerprint in the version file, so its changes would
     * go unversioned. Models belong in the bundle directory.
     *
     * @throws \LogicException on a bundle without BPMN, a name that is not a
     *                         plain file name, a model file name, or a name
     *                         already taken
     */
    public function withGeneratedResource(string $filename, string $content): self
    {
        if ([] === $this->bpmnFiles) {
            throw new \LogicException(sprintf('%s has no process deployment to carry %s.', $this->name, $filename));
        }
        if (1 === preg_match('/\.(bpmn20\.xml|bpmn|bpmn\.xml|dmn|dmn\.xml|cmmn|cmmn\.xml)$/i', $filename)) {
            throw new \LogicException(sprintf('Cannot add generated resource "%s" to %s: models belong in the bundle directory, where they are versioned.', $filename, $this->name));
        }
        if ('' === $filename || basename($filename) !== $filename || \in_array($filename, $this->resourceNames(), true)) {
            throw new \LogicException(sprintf('Cannot add generated resource "%s" to %s: the name is taken or not a plain file name.', $filename, $this->name));
        }

        return new self(
            $this->directory,
            $this->name,
            $this->bpmnFiles,
            $this->dmnFiles,
            $this->eventFiles,
            [...$this->generatedResources, $filename => $content],
            $this->versionFile,
        );
    }

    /** Path of the bundle's version file, null when it has none. */
    public function versionFile(): ?string
    {
        return $this->versionFile;
    }

    /** @return array<string, string> file name => content */
    public function generatedResources(): array
    {
        return $this->generatedResources;
    }

    /**
     * The idempotency marker: a checksum over the model contents keyed by file
     * name, plus the generated resources. Never over the built `.bar`: a zip
     * embeds timestamps, so its bytes differ on every run. It covers all three
     * repositories, so a changed `.dmn` alone still counts as a change. A
     * generator that is not deterministic therefore creates a new deployment
     * on every run.
     */
    public function marker(): string
    {
        $entries = [];
        foreach ($this->files() as $file) {
            $entries[basename($file)] = hash('sha256', self::read($file));
        }
        foreach ($this->generatedResources as $filename => $content) {
            $entries[$filename] = hash('sha256', $content);
        }
        if (null !== $this->versionFile) {
            $entries[ModelVersionLock::FILE] = hash('sha256', self::read($this->versionFile));
        }
        ksort($entries);

        $lines = '';
        foreach ($entries as $filename => $hash) {
            $lines .= $filename . "\0" . $hash . "\n";
        }

        return self::MARKER_PREFIX . hash('sha256', $lines);
    }

    /**
     * The `.bar` as bytes: BPMN, form schemas, the version file and generated
     * resources, flat, plus the {@see marker()} under $markerResource.
     *
     * @throws \LogicException when $markerResource collides with a resource
     */
    public function archive(string $markerResource): string
    {
        if (\in_array($markerResource, $this->resourceNames(), true)) {
            throw new \LogicException(sprintf('%s already has a resource named %s, the name of the checksum marker.', $this->name, $markerResource));
        }

        $files = [];
        foreach ($this->bpmnFiles as $file) {
            $files[basename($file)] = self::read($file);
        }
        if (null !== $this->versionFile) {
            $files[ModelVersionLock::FILE] = self::read($this->versionFile);
        }

        return BarArchive::pack([...$files, ...$this->generatedResources, $markerResource => $this->marker()]);
    }

    public static function read(string $file): string
    {
        $content = @file_get_contents($file);
        if (false === $content) {
            throw new \RuntimeException(sprintf('Cannot read %s', $file));
        }

        return $content;
    }

    /** @return list<string> */
    private function resourceNames(): array
    {
        // The version file name is reserved even without one: only the
        // committed file may say which model version a deployment carries.
        return [...array_map('basename', $this->files()), ...array_keys($this->generatedResources), ModelVersionLock::FILE];
    }

    private static function subdirectory(string $directory, string $name): string
    {
        return is_dir($directory . '/' . $name) ? $directory . '/' . $name : $directory;
    }

    /** @return list<string> */
    private static function matching(string $directory, string $pattern): array
    {
        $found = glob($directory . '/' . $pattern) ?: [];
        sort($found);

        return array_values($found);
    }
}
