<?php

namespace App\Services\HolySee;

class HolySeeCatalogValidator
{
    public const VALID_CURIA_GROUPS = [
        'supreme_pontiff',
        'secretariat',
        'dicastery',
        'tribunal',
        'economic',
        'office',
    ];

    public const VALID_CARDINAL_ORDERS = [
        'cardinal_bishop',
        'cardinal_priest',
        'cardinal_deacon',
    ];

    /**
     * Require strict HTTPS and an exact official Holy See / Nunciature host boundary.
     */
    public function isAllowedOfficialUrl(?string $url): bool
    {
        if (! is_string($url) || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        $suffixes = config('holy_see.allowed_host_suffixes', ['.va', 'vatican.va', 'nuntiususa.org']);

        foreach ($suffixes as $rawSuffix) {
            $suffix = strtolower(trim((string) $rawSuffix));
            if ($suffix === '') {
                continue;
            }

            if (str_starts_with($suffix, '.')) {
                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    return true;
                }
            } elseif ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate the Roman Curia catalog before writing. Returns an array of error messages.
     *
     * @param  array<string, mixed>  $catalog
     * @param  array<string, mixed>|null  $previousCatalog
     * @return array<int, string>
     */
    public function validateCuriaCatalog(array $catalog, ?array $previousCatalog = null): array
    {
        $errors = [];
        $institutions = $catalog['institutions'] ?? null;

        if (! is_array($institutions) || ! array_is_list($institutions) || $institutions === []) {
            return ['Curia catalog must contain a non-empty institutions list.'];
        }

        $minInstitutions = (int) config('holy_see.safety.min_institutions', 25);
        if (count($institutions) < $minInstitutions) {
            $errors[] = sprintf(
                'Curia institution count (%d) is below minimum threshold (%d).',
                count($institutions),
                $minInstitutions
            );
        }

        $previousCount = is_array($previousCatalog['institutions'] ?? null)
            ? count($previousCatalog['institutions'])
            : 0;
        $maxDropPercent = (float) config('holy_see.safety.max_institution_drop_percent', 10);

        if ($previousCount > 0) {
            $dropPercent = (($previousCount - count($institutions)) / $previousCount) * 100;
            if ($dropPercent > $maxDropPercent) {
                $errors[] = sprintf(
                    'Curia institution count dropped by %.1f%% (%d -> %d), exceeding max allowed drop of %.1f%%.',
                    $dropPercent,
                    $previousCount,
                    count($institutions),
                    $maxDropPercent
                );
            }
        }

        $seenSlugs = [];
        $bySlug = [];

        foreach ($institutions as $index => $item) {
            if (! is_array($item)) {
                $errors[] = "Curia entry at index {$index} must be an object.";

                continue;
            }

            $slug = trim((string) ($item['slug'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));
            $group = trim((string) ($item['curia_group'] ?? ''));
            $website = $item['website'] ?? null;

            if ($slug === '') {
                $errors[] = "Curia entry at index {$index} is missing a slug.";
            } elseif (isset($seenSlugs[$slug])) {
                $errors[] = "Duplicate Curia slug '{$slug}'.";
            } else {
                $seenSlugs[$slug] = true;
                $bySlug[$slug] = $item;
            }

            if ($name === '') {
                $errors[] = "Curia entry '{$slug}' (index {$index}) is missing a name.";
            }

            if (! in_array($group, self::VALID_CURIA_GROUPS, true)) {
                $errors[] = "Curia entry '{$slug}' has invalid curia_group '{$group}'.";
            }

            if ($website !== null && trim((string) $website) !== '' && ! $this->isAllowedOfficialUrl((string) $website)) {
                $errors[] = "Curia entry '{$slug}' has non-official or non-HTTPS website '{$website}'.";
            }
        }

        foreach (['office_of_the_supreme_pontiff', 'apostolic_nunciature_usa'] as $requiredSlug) {
            if (! isset($bySlug[$requiredSlug])) {
                $errors[] = "Required Curia entry '{$requiredSlug}' is missing.";

                continue;
            }

            $leaderName = trim((string) ($bySlug[$requiredSlug]['leader_name'] ?? ''));
            if ($leaderName === '') {
                $errors[] = "Required Curia entry '{$requiredSlug}' cannot have a blank leader_name.";
            }
        }

        return $errors;
    }

    /**
     * Validate the Cardinals catalog before writing. Returns an array of error messages.
     *
     * @param  array<int, mixed>  $cardinals
     * @param  array<int, mixed>|null  $previousCardinals
     * @return array<int, string>
     */
    public function validateCardinalsCatalog(array $cardinals, ?array $previousCardinals = null): array
    {
        $errors = [];

        if (! array_is_list($cardinals) || $cardinals === []) {
            return ['Cardinals catalog must be a non-empty JSON list.'];
        }

        $minCardinals = (int) config('holy_see.safety.min_cardinals', 10);
        if (count($cardinals) < $minCardinals) {
            $errors[] = sprintf(
                'Cardinals count (%d) is below minimum threshold (%d).',
                count($cardinals),
                $minCardinals
            );
        }

        $previousCount = is_array($previousCardinals) ? count($previousCardinals) : 0;
        $maxDropPercent = (float) config('holy_see.safety.max_cardinal_drop_percent', 20);

        if ($previousCount > 0) {
            $dropPercent = (($previousCount - count($cardinals)) / $previousCount) * 100;
            if ($dropPercent > $maxDropPercent) {
                $errors[] = sprintf(
                    'Cardinals count dropped by %.1f%% (%d -> %d), exceeding max allowed drop of %.1f%%.',
                    $dropPercent,
                    $previousCount,
                    count($cardinals),
                    $maxDropPercent
                );
            }
        }

        $seenNames = [];

        foreach ($cardinals as $index => $cardinal) {
            if (! is_array($cardinal)) {
                $errors[] = "Cardinal entry at index {$index} must be an object.";

                continue;
            }

            $name = trim((string) ($cardinal['name'] ?? ''));
            $order = trim((string) ($cardinal['order'] ?? ''));
            $seeOrOffice = trim((string) ($cardinal['see_or_office'] ?? ''));
            $country = trim((string) ($cardinal['country'] ?? ''));
            $vaticanUrl = $cardinal['vatican_url'] ?? null;

            if ($name === '') {
                $errors[] = "Cardinal entry at index {$index} is missing a name.";
            } elseif (isset($seenNames[mb_strtolower($name)])) {
                $errors[] = "Duplicate Cardinal name '{$name}'.";
            } else {
                $seenNames[mb_strtolower($name)] = true;
            }

            if (! in_array($order, self::VALID_CARDINAL_ORDERS, true)) {
                $errors[] = "Cardinal '{$name}' has invalid canonical order '{$order}'.";
            }

            if ($seeOrOffice === '') {
                $errors[] = "Cardinal '{$name}' is missing see_or_office.";
            }

            if ($country === '') {
                $errors[] = "Cardinal '{$name}' is missing country.";
            }

            if (! is_bool($cardinal['is_us'] ?? null)) {
                $errors[] = "Cardinal '{$name}' must have a boolean is_us flag.";
            }

            if (! is_bool($cardinal['is_elector'] ?? null)) {
                $errors[] = "Cardinal '{$name}' must have a boolean is_elector flag.";
            }

            if ($vaticanUrl !== null && trim((string) $vaticanUrl) !== '' && ! $this->isAllowedOfficialUrl((string) $vaticanUrl)) {
                $errors[] = "Cardinal '{$name}' has non-official or non-HTTPS vatican_url '{$vaticanUrl}'.";
            }
        }

        return $errors;
    }
}
