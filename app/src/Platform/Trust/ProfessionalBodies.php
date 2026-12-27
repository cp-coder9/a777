<?php

declare(strict_types=1);

namespace Architex\Platform\Trust;

/**
 * South African statutory councils for the built-environment professions, as
 * listed under the Council for the Built Environment (CBE), plus the valuers'
 * council. One list, used by verification and by the trust register.
 */
final class ProfessionalBodies
{
    /** @var array<string,array{name:string,professions:string}> */
    public const BODIES = [
        'SACAP' => ['name' => 'South African Council for the Architectural Profession', 'professions' => 'Architects, senior architectural technologists, architectural technologists, draughtspersons'],
        'ECSA' => ['name' => 'Engineering Council of South Africa', 'professions' => 'Engineers, engineering technologists, certificated engineers, engineering technicians'],
        'SACQSP' => ['name' => 'South African Council for the Quantity Surveying Profession', 'professions' => 'Quantity surveyors'],
        'SACPCMP' => ['name' => 'South African Council for the Project and Construction Management Professions', 'professions' => 'Construction project managers, construction managers, health and safety professionals'],
        'SACPLAN' => ['name' => 'South African Council for Planners', 'professions' => 'Town and regional planners'],
        'SAGC' => ['name' => 'South African Geomatics Council', 'professions' => 'Land surveyors, geomatics professionals'],
        'SACLAP' => ['name' => 'South African Council for the Landscape Architectural Profession', 'professions' => 'Landscape architects, landscape technologists'],
        'SACPVP' => ['name' => 'South African Council for the Property Valuers Profession', 'professions' => 'Property valuers'],
    ];

    /** Common alternative spellings mapped to the council code. */
    private const ALIASES = [
        'SACPLAN' => 'SACPLAN', 'SA COUNCIL FOR PLANNERS' => 'SACPLAN', 'SOUTH AFRICAN COUNCIL FOR PLANNERS' => 'SACPLAN',
        'PLATO' => 'SAGC', 'SAGC' => 'SAGC', 'SOUTH AFRICAN GEOMATICS COUNCIL' => 'SAGC',
    ];

    public static function normalise(?string $body): ?string
    {
        if ($body === null) return null;
        $key = strtoupper(trim(preg_replace('/\s+/', ' ', $body) ?? ''));
        if ($key === '') return null;
        if (isset(self::BODIES[$key])) return $key;
        return self::ALIASES[$key] ?? null;
    }

    public static function isKnown(?string $body): bool
    {
        return self::normalise($body) !== null;
    }

    /**
     * Registration numbers differ by council and category and are confirmed
     * against the council's public register at review. This check only rejects
     * values that cannot be a registration number: 2 to 40 characters of
     * letters, digits, spaces, '/', '-' and '.', starting with a letter or
     * digit. Anything else (quotes, semicolons, markup) is rejected.
     */
    public static function normaliseNumber(?string $number): ?string
    {
        if ($number === null) return null;
        $value = strtoupper(trim(preg_replace('/\s+/', ' ', $number) ?? ''));
        if (strlen($value) < 2 || strlen($value) > 40) return null;
        if (preg_match('/\A[A-Z0-9][A-Z0-9 \/.\-]*\z/', $value) !== 1) return null;
        return $value;
    }

    /** @return list<array{code:string,name:string,professions:string}> */
    public static function catalogue(): array
    {
        $out = [];
        foreach (self::BODIES as $code => $row) $out[] = ['code' => $code] + $row;
        return $out;
    }
}
