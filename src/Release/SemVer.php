<?php

namespace TheatreCMS\Release;

/**
 * A release version as the release command (RoboFile::release) writes them:
 * MAJOR.MINOR.PATCH with an optional -label.N prerelease suffix, e.g. 0.2.0-alpha.1.
 *
 * Ordered by semantic-version precedence, not by git's tag sort: a release outranks
 * every prerelease of the same version (0.2.0 > 0.2.0-alpha.1), and prereleases compare
 * by label (alpha < beta < rc), then by number.
 */
final class SemVer
{
    public function __construct(
        public readonly int $major,
        public readonly int $minor,
        public readonly int $patch,
        public readonly ?string $preLabel = null,
        public readonly int $preNumber = 0,
    ) {
    }

    /**
     * Parses "0.2.0" or "0.2.0-alpha.1" (no leading "v"); null for anything else.
     */
    public static function parse(string $version): ?self
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)(?:-([a-z]+)\.(\d+))?$/', $version, $m)) {
            return null;
        }

        return new self(
            (int) $m[1],
            (int) $m[2],
            (int) $m[3],
            ($m[4] ?? '') !== '' ? $m[4] : null,
            (int) ($m[5] ?? 0),
        );
    }

    /**
     * Negative, zero or positive as $a is lower than, equal to or higher than $b.
     */
    public static function compare(self $a, self $b): int
    {
        $byNumber = [$a->major, $a->minor, $a->patch] <=> [$b->major, $b->minor, $b->patch];
        if ($byNumber !== 0) {
            return $byNumber;
        }

        if ($a->preLabel === null || $b->preLabel === null) {
            // A release (no label) outranks its prereleases.
            return ($a->preLabel === null) <=> ($b->preLabel === null);
        }

        return [$a->preLabel, $a->preNumber] <=> [$b->preLabel, $b->preNumber];
    }

    public function isPrerelease(): bool
    {
        return $this->preLabel !== null;
    }

    public function __toString(): string
    {
        $version = "$this->major.$this->minor.$this->patch";

        return $this->preLabel === null ? $version : "$version-$this->preLabel.$this->preNumber";
    }
}
