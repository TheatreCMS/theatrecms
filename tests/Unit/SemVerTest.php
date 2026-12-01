<?php

namespace TheatreCMS\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheatreCMS\Release\SemVer;

class SemVerTest extends TestCase
{
    public function testParsesReleasesAndPrereleases(): void
    {
        $release = SemVer::parse('1.2.3');
        $this->assertSame([1, 2, 3, null], [$release->major, $release->minor, $release->patch, $release->preLabel]);
        $this->assertFalse($release->isPrerelease());

        $pre = SemVer::parse('0.2.0-alpha.4');
        $this->assertSame(['alpha', 4], [$pre->preLabel, $pre->preNumber]);
        $this->assertTrue($pre->isPrerelease());
        $this->assertSame('0.2.0-alpha.4', (string) $pre);
    }

    #[DataProvider('invalidVersions')]
    public function testRejectsOtherFormats(string $version): void
    {
        $this->assertNull(SemVer::parse($version));
    }

    public static function invalidVersions(): array
    {
        return [['v1.2.3'], ['1.2'], ['1.2.3-alpha'], ['1.2.3-Alpha.1'], ['latest'], ['']];
    }

    #[DataProvider('ordered')]
    public function testOrdersBySemverPrecedence(string $lower, string $higher): void
    {
        $this->assertLessThan(0, SemVer::compare(SemVer::parse($lower), SemVer::parse($higher)));
        $this->assertGreaterThan(0, SemVer::compare(SemVer::parse($higher), SemVer::parse($lower)));
    }

    public static function ordered(): array
    {
        return [
            'release beats its prerelease' => ['0.2.0-alpha.1', '0.2.0'],
            'release beats a later-numbered prerelease' => ['0.2.0-rc.9', '0.2.0'],
            'prerelease number' => ['0.2.0-alpha.1', '0.2.0-alpha.2'],
            'prerelease number is numeric' => ['0.2.0-alpha.2', '0.2.0-alpha.10'],
            'prerelease label' => ['0.2.0-alpha.9', '0.2.0-beta.1'],
            'next patch beats prerelease of it' => ['0.2.0', '0.2.1-alpha.1'],
            'major' => ['0.9.9', '1.0.0'],
            'minor is numeric' => ['0.2.0', '0.10.0'],
        ];
    }

    public function testEqualVersionsCompareEqual(): void
    {
        $this->assertSame(0, SemVer::compare(SemVer::parse('0.2.0-alpha.1'), SemVer::parse('0.2.0-alpha.1')));
        $this->assertSame(0, SemVer::compare(SemVer::parse('1.0.0'), SemVer::parse('1.0.0')));
    }
}
