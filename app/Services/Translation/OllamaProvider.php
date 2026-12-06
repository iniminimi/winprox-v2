<?php

namespace App\Services\Translation;

use App\Support\Translation\LocaleSupport;
use App\Support\Translation\TranslationOutputGuard;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaProvider implements TranslationProviderInterface
{
    public function translate(string $text, string $targetLanguage, ?string $sourceLanguage = null): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        if (! config('ollama.enabled', true)) {
            return $text;
        }

        $targetLocale = LocaleSupport::normalize($targetLanguage);
        $sourceLocale = LocaleSupport::normalize($sourceLanguage);
        $targetLabel = LocaleSupport::languageLabel($targetLocale);
        $sourceLabel = LocaleSupport::languageLabel($sourceLocale);

        $prompt = "You are a professional translator.\n"
            ."Translate the text inside <text></text> from {$sourceLabel} to {$targetLabel}.\n"
            ."Reply with ONLY the {$targetLabel} translation.\n"
            ."No quotes, no preface, no explanation, no questions.\n"
            ."Do not copy the {$sourceLabel} wording unless a proper noun or code must stay unchanged.\n"
            .'<text>'.$text.'</text>';

        $numPredict = min(512, max(48, (int) ceil(mb_strlen($text) / 3)));
        $translated = '';

        // Eén vastgelopen aanvraag houdt de runner bezet. Sluiten en één keer opnieuw proberen.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $translated = $this->generate($prompt, $numPredict);
                break;
            } catch (\Throwable $exception) {
                Log::warning('ollama.translation_unreachable', [
                    'target' => $targetLocale,
                    'source' => $sourceLocale,
                    'attempt' => $attempt,
                    'message' => $exception->getMessage(),
                ]);
                $translated = '';
            }
        }

        $translated = $this->stripWrappingQuotes(trim($translated));
        $translated = $this->stripTranslationLabelPrefix($translated, $targetLabel);

        if (
            $translated === ''
            || TranslationOutputGuard::isUnusable($translated, $text)
            || TranslationOutputGuard::isUntranslatedEcho($translated, $text, $targetLocale, $sourceLocale)
        ) {
            Log::warning('ollama.translation_unusable', [
                'target' => $targetLocale,
                'source' => $sourceLocale,
                'source_len' => mb_strlen($text),
                'output_len' => mb_strlen($translated),
            ]);

            return '';
        }

        return $translated;
    }

    private function generate(string $prompt, int $numPredict): string
    {
        $timeout = max(30, (int) config('ollama.timeout', 300));
        $readTimeout = max(20, (int) config('ollama.read_timeout', 120));

        $response = Http::timeout($timeout)
            ->withOptions([
                'stream' => true,
                'read_timeout' => $readTimeout,
                'connect_timeout' => 10,
            ])
            ->post(config('ollama.url').'/api/generate', [
                'model' => config('ollama.model', 'llama3.1'),
                'prompt' => $prompt,
                'stream' => true,
                'keep_alive' => '30m',
                'options' => [
                    'temperature' => 0,
                    'num_ctx' => max(512, (int) config('ollama.num_ctx', 4096)),
                    'num_predict' => $numPredict,
                ],
            ]);

        if (! $response->successful()) {
            Log::warning('ollama.translation_failed', [
                'status' => $response->status(),
            ]);

            return '';
        }

        return $this->collectGeneratedText($response);
    }

    private function collectGeneratedText(Response $response): string
    {
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $text = '';

        while (! $body->eof()) {
            $buffer .= $body->read(8192);

            while (($break = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $break);
                $buffer = substr($buffer, $break + 1);
                $text .= $this->textFromGenerateLine($line);
            }
        }

        if (trim($buffer) !== '') {
            $text .= $this->textFromGenerateLine($buffer);
        }

        return $text;
    }

    private function textFromGenerateLine(string $line): string
    {
        $line = trim($line);
        if ($line === '') {
            return '';
        }

        $decoded = json_decode($line, true);
        if (! is_array($decoded)) {
            return '';
        }

        return (string) ($decoded['response'] ?? '');
    }

    private function stripWrappingQuotes(string $text): string
    {
        if (
            (str_starts_with($text, '"') && str_ends_with($text, '"'))
            || (str_starts_with($text, "'") && str_ends_with($text, "'"))
        ) {
            return trim(substr($text, 1, -1));
        }

        return $text;
    }

    private function stripTranslationLabelPrefix(string $text, string $targetLabel): string
    {
        $patterns = [
            '/^'.$targetLabel.'\s*translation\s*:\s*/iu',
            '/^translation\s*:\s*/iu',
            '/^translated\s*text\s*:\s*/iu',
        ];

        foreach ($patterns as $pattern) {
            $stripped = preg_replace($pattern, '', $text);
            if (is_string($stripped) && trim($stripped) !== '') {
                $text = trim($stripped);
            }
        }

        return $text;
    }
}
