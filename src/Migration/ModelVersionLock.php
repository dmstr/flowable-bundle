<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * The version file of a process bundle, `model-versions.json` next to the
 * BPMN: per process key the {@see ModelVersion}, the version before it and a
 * fingerprint of the model.
 *
 * ```json
 * {
 *     "orderProcess": { "version": "2026-12-10.1", "previous": "2026-11-15.1", "sha256": "9f2c…" }
 * }
 * ```
 *
 * The file is committed and travels inside every `.bar`, so each deployment
 * carries the model version of its definitions ({@see VersionFileResolver}).
 *
 * The fingerprint covers what the engine executes, not the file
 * ({@see fingerprints()}): the `<process>` element plus the definitions it
 * references (messages, signals, errors, escalations, item definitions),
 * canonicalized so that formatting does not count. Diagram layout
 * (`bpmndi`) does not count either, and two processes in one file have one
 * fingerprint each. A changed fingerprint without a new version is a
 * finding; `flowable:process:versions --update` writes the new version.
 *
 * The algorithm is part of the file format: changing it would report every
 * committed fingerprint as a model change.
 *
 * `previous` records which version a change replaced, so a check can ask for
 * the migration between the two. A process without `previous` is new, or was
 * adopted with the version {@see ModelVersion::INITIAL} (`--baseline`): a
 * process that runs since before the file existed keeps the version its
 * deployments already have.
 */
final readonly class ModelVersionLock
{
    public const string FILE = 'model-versions.json';

    private const string BPMN_NS = 'http://www.omg.org/spec/BPMN/20100524/MODEL';

    private const string BPMNDI_NS = 'http://www.omg.org/spec/BPMN/20100524/DI';

    /**
     * @param array<string, array{version: ModelVersion, previous: ?ModelVersion, sha256: ?string}> $entries
     */
    private function __construct(private array $entries)
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * `previous` and `sha256` may be missing; a missing fingerprint is a
     * finding of {@see findings()}. A present one is a SHA-256 in hex.
     *
     * @throws \UnexpectedValueException when the JSON or an entry is not valid
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \UnexpectedValueException(sprintf('%s is not valid JSON: %s', self::FILE, $e->getMessage()), 0, $e);
        }
        if (!\is_array($data) || (array_is_list($data) && [] !== $data)) {
            throw new \UnexpectedValueException(sprintf('%s is not a JSON object.', self::FILE));
        }

        $entries = [];
        foreach ($data as $key => $entry) {
            if (!\is_string($key) || !\is_array($entry) || !\is_string($entry['version'] ?? null)
                || !\is_string($entry['previous'] ?? '') || !\is_string($entry['sha256'] ?? '')) {
                throw new \UnexpectedValueException(sprintf('%s: entry "%s" needs a string "version"; "previous" and "sha256" are strings as well.', self::FILE, (string) $key));
            }
            if (isset($entry['sha256']) && 1 !== preg_match('/^[0-9a-f]{64}$/', $entry['sha256'])) {
                throw new \UnexpectedValueException(sprintf('%s: entry "%s": "sha256" must be 64 lowercase hex characters; run flowable:process:versions --update to write it.', self::FILE, $key));
            }
            try {
                $entries[$key] = [
                    'version' => ModelVersion::fromString($entry['version']),
                    'previous' => isset($entry['previous']) ? ModelVersion::fromString($entry['previous']) : null,
                    'sha256' => $entry['sha256'] ?? null,
                ];
            } catch (\InvalidArgumentException $e) {
                throw new \UnexpectedValueException(sprintf('%s: entry "%s": %s', self::FILE, $key, $e->getMessage()), 0, $e);
            }
        }

        return new self($entries);
    }

    /** The version file of a bundle directory, null when there is none. */
    public static function fromDirectory(string $directory): ?self
    {
        $file = rtrim($directory, '/') . '/' . self::FILE;
        if (!is_file($file)) {
            return null;
        }
        $json = @file_get_contents($file);
        if (false === $json) {
            throw new \RuntimeException(sprintf('Cannot read %s', $file));
        }

        return self::fromJson($json);
    }

    /**
     * Fingerprint per `<process>` of one BPMN document.
     *
     * Each covers the `<process>` element and every other child of
     * `<definitions>` except processes, `<collaboration>` and diagram
     * interchange: a `<message>`, `<signal>`, `<error>`, `<escalation>` or
     * `<itemDefinition>` is referenced by id from inside the process, and
     * renaming one changes correlation or which error a boundary event
     * catches. Elements are canonicalized with exclusive C14N, without
     * comments and without whitespace-only text, so neither an unused
     * namespace declaration nor re-indentation counts as a change; shared
     * definitions are sorted, so their order does not count either.
     *
     * @return array<string, string> process key => sha256
     *
     * @throws \UnexpectedValueException when the document is not XML
     */
    public static function fingerprints(string $bpmnXml): array
    {
        $document = new \DOMDocument();
        $document->preserveWhiteSpace = false;
        if (!@$document->loadXML($bpmnXml) || null === $document->documentElement) {
            throw new \UnexpectedValueException('The BPMN document is not valid XML.');
        }

        $processes = [];
        $shared = [];
        foreach ($document->documentElement->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $bpmn = self::BPMN_NS === $child->namespaceURI;
            if ($bpmn && 'process' === $child->localName) {
                $processes[] = $child;
            } elseif (!($bpmn && 'collaboration' === $child->localName) && self::BPMNDI_NS !== $child->namespaceURI) {
                $shared[] = self::canonical($child);
            }
        }
        sort($shared);

        $fingerprints = [];
        foreach ($processes as $process) {
            $key = $process->getAttribute('id');
            if ('' !== $key) {
                $fingerprints[$key] = hash('sha256', implode("\n", [self::canonical($process), ...$shared]));
            }
        }

        return $fingerprints;
    }

    private static function canonical(\DOMElement $element): string
    {
        $c14n = $element->C14N(true, false);
        if (false === $c14n) {
            throw new \UnexpectedValueException(sprintf('Cannot canonicalize <%s>.', $element->localName));
        }

        return $c14n;
    }

    /**
     * Fingerprints of all `*.bpmn20.xml` among $files, sorted by key.
     *
     * @param list<string> $files
     *
     * @return array<string, string> process key => sha256
     *
     * @throws \UnexpectedValueException when two files define the same process key
     */
    public static function fingerprintsOfFiles(array $files): array
    {
        $fingerprints = [];
        foreach ($files as $file) {
            if (!str_ends_with($file, '.bpmn20.xml')) {
                continue;
            }
            $xml = @file_get_contents($file);
            if (false === $xml) {
                throw new \RuntimeException(sprintf('Cannot read %s', $file));
            }
            foreach (self::fingerprints($xml) as $key => $sha256) {
                if (isset($fingerprints[$key])) {
                    throw new \UnexpectedValueException(sprintf('Process "%s" is defined twice (again in %s).', $key, basename($file)));
                }
                $fingerprints[$key] = $sha256;
            }
        }
        ksort($fingerprints);

        return $fingerprints;
    }

    public function version(string $processKey): ?ModelVersion
    {
        return $this->entries[$processKey]['version'] ?? null;
    }

    public function previous(string $processKey): ?ModelVersion
    {
        return $this->entries[$processKey]['previous'] ?? null;
    }

    /** @return array<string, ModelVersion> process key => version */
    public function versions(): array
    {
        return array_map(static fn (array $entry): ModelVersion => $entry['version'], $this->entries);
    }

    /**
     * Where the file does not match the models, as readable findings.
     *
     * @param array<string, string> $fingerprints process key => sha256
     *
     * @return list<string>
     */
    public function findings(array $fingerprints): array
    {
        $findings = [];
        foreach ($fingerprints as $key => $sha256) {
            $entry = $this->entries[$key] ?? null;
            if (null === $entry) {
                $findings[] = sprintf('%s: missing in %s.', $key, self::FILE);
            } elseif (null === $entry['sha256']) {
                $findings[] = sprintf('%s: no fingerprint in %s.', $key, self::FILE);
            } elseif ($entry['sha256'] !== $sha256) {
                $findings[] = sprintf('%s: the model changed, but %s still says %s.', $key, self::FILE, $entry['version']);
            }
        }
        foreach (array_keys(array_diff_key($this->entries, $fingerprints)) as $key) {
            $findings[] = sprintf('%s: listed in %s, but no BPMN defines it.', $key, self::FILE);
        }

        return $findings;
    }

    /**
     * The file after a model change: a changed process gets the next version
     * of $today ({@see ModelVersion::next()}) and remembers the one it
     * replaces; a process missing from the file gets the first version of
     * $today, or {@see ModelVersion::INITIAL} with $baseline; an entry without
     * fingerprint gets one and keeps its version; processes no BPMN defines
     * any more are dropped.
     *
     * $committed is the file as committed ({@see CommittedVersionFile}). A
     * changed process whose version differs from the committed one was
     * already counted up for this change: it keeps version and `previous`
     * and only gets the new fingerprint, so editing a model twice before the
     * commit yields one version, not two. Without $committed every change
     * counts up; an empty $committed keeps every version (`--amend`). The
     * version `initial` is never kept: it names the model that was deployed
     * before the file existed, so a change to it always counts.
     *
     * @param array<string, string> $fingerprints process key => sha256
     */
    public function updated(array $fingerprints, \DateTimeImmutable $today, bool $baseline = false, ?self $committed = null): self
    {
        $entries = [];
        foreach ($fingerprints as $key => $sha256) {
            $entry = $this->entries[$key] ?? null;
            if (null === $entry) {
                $entries[$key] = ['version' => $baseline ? ModelVersion::initial() : ModelVersion::initial()->next($today), 'previous' => null, 'sha256' => $sha256];
            } elseif (null === $entry['sha256'] || $entry['sha256'] === $sha256 || self::uncommitted($entry['version'], $committed?->version($key), $committed)) {
                $entries[$key] = ['sha256' => $sha256] + $entry;
            } else {
                $entries[$key] = ['version' => $entry['version']->next($today), 'previous' => $entry['version'], 'sha256' => $sha256];
            }
        }
        ksort($entries);

        return new self($entries);
    }

    /** Whether $version was written after the commit $committed stands for. */
    private static function uncommitted(ModelVersion $version, ?ModelVersion $committedVersion, ?self $committed): bool
    {
        if (null === $committed || $version->isInitial()) {
            return false;
        }

        return null === $committedVersion || !$committedVersion->equals($version);
    }

    public function toJson(): string
    {
        $data = [];
        foreach ($this->entries as $key => $entry) {
            $data[$key] = array_filter([
                'version' => (string) $entry['version'],
                'previous' => null !== $entry['previous'] ? (string) $entry['previous'] : null,
                'sha256' => $entry['sha256'],
            ], static fn (?string $value): bool => null !== $value);
        }

        return json_encode((object) $data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n";
    }
}
