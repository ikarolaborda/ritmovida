<?php

declare(strict_types=1);

namespace App\Actions\Health;

use App\Models\User;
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
    public function execute(User $user, EnergyBalance $balance): ?string
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-5-mini');

        try {
            $response = Prism::text()
                ->using($provider, $model)
                ->withPrompt($this->prompt($balance))
                ->asText();

            $text = trim($response->text);

            return $text !== '' ? $text : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function prompt(EnergyBalance $balance): string
    {
        $language = $this->languageName((string) app()->getLocale());

        $deficitOrSurplus = $balance->isDeficit() ? 'deficit' : 'surplus';

        return 'You are a concise health coach. Interpret these already-calculated calorie figures for today '
            .'and give one short, encouraging, actionable paragraph (max 3 sentences). Do not recompute or restate '
            .'every number; focus on what it means and one next step. Today: food eaten '.$balance->foodKcal.' kcal; '
            .'resting burn (BMR) '.$balance->bmrKcal.' kcal; exercise '.$balance->exerciseKcal.' kcal; movement '
            .$balance->movementKcal.' kcal; net energy balance '.$balance->balanceKcal.' kcal (negative means a '
            .'calorie deficit). The user is currently in a '.$deficitOrSurplus.'. Respond in '.$language.'.';
    }

    private function languageName(string $locale): string
    {
        return match (true) {
            str_starts_with($locale, 'pt') => 'Brazilian Portuguese (pt-BR)',
            str_starts_with($locale, 'es') => 'Spanish',
            default => 'English',
        };
    }
}
