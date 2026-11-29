<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Asks TypeSafe AI's Jev model one choice question, for the suggesters.
 */
class Jev
{
    private const URL = 'https://api.typesafe.ai/v1/systemone';

    /**
     * Whether a TypeSafe API key is set, so suggestions are only asked for
     * when there can be one.
     */
    public static function isEnabled(): bool
    {
        $key = config('services.typesafe.key');

        return is_string($key) && $key !== '';
    }

    /**
     * Ask one choice question about the state, with the criteria as the
     * options. Returns Jev's choice and its confidence from 0 to 1, or null,
     * rather than failing, when there is no API key, Jev errors or times out,
     * or the answer is malformed. The choice is not checked against the
     * criteria, so callers must do that.
     *
     * @param  array<string, mixed>  $state
     * @param  array<array-key, mixed>  $criteria
     * @return array{choice: string, confidence: float}|null
     */
    public function choose(string $question, array $state, string $instructions, array $criteria): ?array
    {
        if (! self::isEnabled()) {
            return null;
        }

        try {
            $response = Http::withToken(config()->string('services.typesafe.key'))
                ->acceptJson()
                ->timeout(config()->float('services.typesafe.timeout'))
                ->post(self::URL, [
                    'model' => config()->string('services.typesafe.model'),
                    'state' => $state,
                    'questions' => [
                        $question => [
                            'type' => 'choice',
                            'instructions' => $instructions,
                            'criteria' => $criteria,
                        ],
                    ],
                ])
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return null;
        }

        $choice = $response->json("answers.{$question}.choice");
        $confidence = $response->json("answers.{$question}.confidence");

        // Every answer is logged before the suggesters check it, so an answer
        // they throw away (not confident enough, "none", or not an option)
        // still shows what Jev said. The values are written into the message
        // itself, not left as placeholders, because `artisan pail` shows the
        // message before the log channels would fill them in.
        if (! is_string($choice) || ! is_numeric($confidence)) {
            Log::debug("Jev gave an answer to the {$question} question that could not be understood.", [
                'question' => $question,
                'state' => $state,
                'answer' => $response->json("answers.{$question}"),
            ]);

            return null;
        }

        $confidence = (float) $confidence;
        $option = array_key_exists($choice, $criteria) ? self::optionName($criteria[$choice]) : null;
        $chose = match (true) {
            ! array_key_exists($choice, $criteria) => "{$choice}, not one of the options,",
            $option === null => $choice,
            default => "{$choice} \"{$option}\"",
        };

        Log::debug("Jev chose {$chose} for the {$question} question, with {$confidence} confidence.", [
            'question' => $question,
            'state' => $state,
            'choice' => $choice,
            'option' => $option,
            'confidence' => $confidence,
        ]);

        return ['choice' => $choice, 'confidence' => $confidence];
    }

    /**
     * A readable name for an option, so the log says what an id or emoji
     * stands for: the text of a plain option (an emoji's description, or
     * "none"), the category's name, or the category and sub-category's names.
     */
    private static function optionName(mixed $option): ?string
    {
        if (is_string($option)) {
            return $option;
        }

        if (! is_array($option) || ! is_string($option['category'] ?? null)) {
            return null;
        }

        return is_string($option['sub_category'] ?? null)
            ? "{$option['category']} › {$option['sub_category']}"
            : $option['category'];
    }
}
