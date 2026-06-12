<?php

declare(strict_types=1);

namespace App\Actions\Health;

use App\Models\User;
use App\Services\Health\DeficitProjection;
use App\Services\Health\EnergyBalance;
use Prism\Prism\Facades\Prism;
use Throwable;

/**
 * Turns an already-computed {@see EnergyBalance} into a short, human coaching note.
 *
 * The AI only ever INTERPRETS the deterministic numbers handed to it — it is told
 * the figures and asked for guidance, never to compute them. Returns null on any
 * provider error so the dashboard silently falls back to the numbers alone (the
 * caller separately guards on a configured API key and the user's AI quota).
 */
final class GenerateEnergyBalanceInsight
{
    public function execute(User $user, EnergyBalance $balance, ?DeficitProjection $projection = null): ?string
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-5-mini');

        try {
            $response = Prism::text()
                ->using($provider, $model)
                ->withPrompt($this->prompt($balance, $projection))
                ->asText();

            $text = trim($response->text);

            return $text !== '' ? $text : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function prompt(EnergyBalance $balance, ?DeficitProjection $projection = null): string
    {
        $language = $this->languageName((string) app()->getLocale());

        $deficitOrSurplus = $balance->isDeficit() ? 'deficit' : 'surplus';

        return 'You are a concise health coach. Interpret these already-calculated calorie figures for today '
            .'and give one short, encouraging, actionable paragraph (max 4 sentences). Do not recompute or restate '
            .'every number; focus on what it means and one next step. Today: food eaten '.$balance->foodKcal.' kcal; '
            .'resting burn (BMR) '.$balance->bmrKcal.' kcal; exercise '.$balance->exerciseKcal.' kcal; movement '
            .$balance->movementKcal.' kcal; net energy balance '.$balance->balanceKcal.' kcal (negative means a '
            .'calorie deficit). The user is currently in a '.$deficitOrSurplus.'.'
            .$this->projectionContext($projection)
            .' All figures were precomputed — interpret them, never recompute, and present any kg projection as an '
            .'estimate. Respond in '.$language.'.';
    }

    /**
     * Extra deterministic trend/goal context so the note can say things like
     * "keep this up and you'll reach 75 kg around July 20" — figures the
     * projection service already derived, never the model's own arithmetic.
     */
    private function projectionContext(?DeficitProjection $projection): string
    {
        if ($projection === null) {
            return '';
        }

        if (! $projection->trendAvailable) {
            return ' There is not yet enough logged-day history for a reliable trend; you may gently encourage '
                .'consistent meal logging so progress projections unlock.';
        }

        $context = ' Trend over the last '.$projection->windowDays.' days ('.$projection->eligibleDays
            .' fully logged days): average daily balance '.$projection->avgDailyBalanceKcal.' kcal, an estimated '
            .'rate of '.$projection->weeklyKgRate.' kg per week ('.$projection->projected30dKg.' kg per 30 days).';

        if ($projection->etaDate !== null && $projection->goalTargetKg !== null) {
            $context .= ' At this rate the user would reach their '.$projection->goalTargetKg
                .' kg goal around '.$projection->etaDate.'.';
        }

        if ($projection->todayAvailable && $projection->remainingKcalToday !== null) {
            $context .= $projection->remainingKcalToday >= 0
                ? ' Today they can still eat about '.$projection->remainingKcalToday
                    .' kcal and stay on their target deficit of '.$projection->todayRequiredDeficitKcal.' kcal.'
                : ' Today they are about '.abs($projection->remainingKcalToday)
                    .' kcal over their target deficit; roughly '.$projection->exerciseHoursToOffset
                    .' hours of exercise would offset it.';
        }

        return $context;
    }

    private function languageName(string $locale): string
    {
        return match (true) {
            str_starts_with($locale, 'pt') => 'Brazilian Portuguese (pt-BR)',
            str_starts_with($locale, 'es') => 'Spanish',
            str_starts_with($locale, 'nl') => 'Dutch (Belgium, nl-BE)',
            default => 'English',
        };
    }
}
