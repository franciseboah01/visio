<?php

namespace App\Services\M3u;

use App\Enums\FilterRuleField;
use App\Enums\FilterRuleOperator;
use App\Enums\FilterRuleType;
use App\Models\M3uFilterRule;
use App\Models\M3uSource;
use Illuminate\Support\Collection;

class M3uFilterEngine
{
    /**
     * Détermine si une entrée M3U passe les filtres rapides + règles include/exclude de la source.
     *
     * @param  Collection<int, M3uFilterRule>  $activeRules
     */
    public function matches(ParsedM3uEntry $entry, M3uSource $source, Collection $activeRules): bool
    {
        if ($source->exclude_geo_blocked && $entry->isGeoBlocked) {
            return false;
        }

        if ($source->exclude_not_247 && $entry->isNot247) {
            return false;
        }

        $includeRules = $activeRules->filter(fn (M3uFilterRule $r): bool => $r->rule_type === FilterRuleType::Include);
        $excludeRules = $activeRules->filter(fn (M3uFilterRule $r): bool => $r->rule_type === FilterRuleType::Exclude);

        // Si au moins une règle INCLUDE existe, l'entrée doit matcher au moins une règle INCLUDE
        if ($includeRules->isNotEmpty()) {
            $included = $includeRules->contains(fn (M3uFilterRule $rule): bool => $this->matchesRule($entry, $rule));
            if (! $included) {
                return false;
            }
        }

        // Si une règle EXCLUDE matche, l'entrée est rejetée
        if ($excludeRules->contains(fn (M3uFilterRule $rule): bool => $this->matchesRule($entry, $rule))) {
            return false;
        }

        return true;
    }

    private function matchesRule(ParsedM3uEntry $entry, M3uFilterRule $rule): bool
    {
        $candidates = $this->extractCandidates($entry, $rule->field);

        if ($candidates === []) {
            return false;
        }

        foreach ($candidates as $candidate) {
            if ($this->compare($candidate, $rule->operator, $rule->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function extractCandidates(ParsedM3uEntry $entry, FilterRuleField $field): array
    {
        return match ($field) {
            FilterRuleField::GroupTitle => $entry->groups,
            FilterRuleField::Country => $entry->country !== null ? [$entry->country] : [],
            FilterRuleField::Language => $entry->language !== null ? [$entry->language] : [],
            FilterRuleField::ChannelName => [$entry->displayName, $entry->sourceName],
            FilterRuleField::TvgId => $entry->tvgId !== null ? [$entry->tvgId] : [],
            FilterRuleField::Quality => $entry->quality !== null ? [$entry->quality] : [],
            FilterRuleField::Url => [$entry->streamUrl],
        };
    }

    private function compare(string $candidate, FilterRuleOperator $operator, string $pattern): bool
    {
        return match ($operator) {
            FilterRuleOperator::Equals => mb_strtolower($candidate) === mb_strtolower($pattern),
            FilterRuleOperator::Contains => str_contains(mb_strtolower($candidate), mb_strtolower($pattern)),
            FilterRuleOperator::StartsWith => str_starts_with(mb_strtolower($candidate), mb_strtolower($pattern)),
            FilterRuleOperator::Regex => $this->safeRegexMatch($pattern, $candidate),
        };
    }

    private function safeRegexMatch(string $pattern, string $subject): bool
    {
        $delimited = str_starts_with($pattern, '/') ? $pattern : '/'.str_replace('/', '\/', $pattern).'/i';

        return @preg_match($delimited, $subject) === 1;
    }
}
