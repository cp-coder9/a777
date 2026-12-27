<?php

declare(strict_types=1);

namespace Architex\Tests\Unit\Trust;

use Architex\Platform\Trust\ProfessionalBodies;
use PHPUnit\Framework\TestCase;

final class ProfessionalBodiesTest extends TestCase
{
    public function testAllSouthAfricanBuiltEnvironmentCouncilsAreKnown(): void
    {
        foreach (['SACAP', 'ECSA', 'SACQSP', 'SACPCMP', 'SACPLAN', 'SAGC', 'SACLAP', 'SACPVP'] as $code) {
            self::assertSame($code, ProfessionalBodies::normalise($code));
            self::assertSame($code, ProfessionalBodies::normalise(strtolower($code)));
        }
        self::assertSame('SACPLAN', ProfessionalBodies::normalise('South African Council for Planners'));
        self::assertSame('SAGC', ProfessionalBodies::normalise('PLATO'));
        self::assertNull(ProfessionalBodies::normalise('ABC'));
        self::assertNull(ProfessionalBodies::normalise(''));
        self::assertCount(8, ProfessionalBodies::catalogue());
    }

    public function testRegistrationNumberFormat(): void
    {
        self::assertSame('A/1234/2010', ProfessionalBodies::normaliseNumber(' a/1234/2010 '));
        self::assertSame('20150123', ProfessionalBodies::normaliseNumber('20150123'));
        self::assertSame('PR ENG 20090123', ProfessionalBodies::normaliseNumber('Pr  Eng 20090123'));
        self::assertSame('PLS-1234', ProfessionalBodies::normaliseNumber('PLS-1234'));
        self::assertSame('PR-9', ProfessionalBodies::normaliseNumber('pr-9'));
        self::assertNull(ProfessionalBodies::normaliseNumber('A'));
        self::assertNull(ProfessionalBodies::normaliseNumber('<b>123</b>'));
        self::assertNull(ProfessionalBodies::normaliseNumber('12;DROP'));
        self::assertNull(ProfessionalBodies::normaliseNumber('-1234'));
        self::assertNull(ProfessionalBodies::normaliseNumber(str_repeat('1', 41)));
    }
}
