<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * The version of a process model as the people who own it see it: a date plus
 * a running number, `2026-12-02.1`, a second change on the same day
 * `2026-12-02.2`. The number is always present.
 *
 * It is not the Flowable definition version: that one counts every deployment
 * and differs between environments, while a model version means the same
 * model everywhere.
 *
 * A deployment that carries no model version (everything deployed before
 * versions were introduced) has the version {@see self::INITIAL}, which sorts
 * before every date.
 *
 * Versions compare by date, then by number as an integer, so `.10` comes after
 * `.2`; never compare their strings.
 */
final readonly class ModelVersion implements \Stringable
{
    public const string INITIAL = 'initial';

    private const string PATTERN = '/^(\d{4})-(\d{2})-(\d{2})\.([1-9]\d{0,5})$/';

    private function __construct(
        private string $date,
        private int $number,
    ) {
    }

    public static function initial(): self
    {
        return new self('', 0);
    }

    /**
     * @throws \InvalidArgumentException for anything but `initial` or `YYYY-MM-DD.N` with a real date and N >= 1
     */
    public static function fromString(string $version): self
    {
        if (self::INITIAL === $version) {
            return self::initial();
        }
        if (1 !== preg_match(self::PATTERN, $version, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException(sprintf('Invalid model version "%s": expected "%s" or a date with a running number, e.g. "2026-12-02.1".', $version, self::INITIAL));
        }

        return new self(sprintf('%s-%s-%s', $m[1], $m[2], $m[3]), (int) $m[4]);
    }

    /**
     * The version a change on $today gets: the next number on the same day,
     * otherwise the first one of $today. A version dated after $today (a
     * clock behind) also gets the next number, so the result is always
     * newer.
     */
    public function next(\DateTimeImmutable $today): self
    {
        $date = $today->format('Y-m-d');

        return !$this->isInitial() && $this->date >= $date ? new self($this->date, $this->number + 1) : new self($date, 1);
    }

    public function isInitial(): bool
    {
        return '' === $this->date;
    }

    /** @return int<-1, 1> */
    public function compare(self $other): int
    {
        return [$this->date, $this->number] <=> [$other->date, $other->number];
    }

    public function equals(self $other): bool
    {
        return 0 === $this->compare($other);
    }

    public function __toString(): string
    {
        return $this->isInitial() ? self::INITIAL : $this->date . '.' . $this->number;
    }
}
