<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocalizationTest extends TestCase
{
    public static function modules(): array
    {
        return [['HisenseTV'], ['HisenseDiscovery']];
    }

    #[DataProvider('modules')]
    public function testTranslationsAreCompleteAndUsed(string $module): void
    {
        $locale = json_decode((string) file_get_contents(__DIR__ . '/../' . $module . '/locale.json'), true);
        $texts = array_unique(array_merge($this->formTexts($module), $this->codeTexts($module)));

        $this->assertEqualsCanonicalizing(array_values($texts), array_keys($locale['translations']['de']));
        foreach ($texts as $text) {
            $this->assertDoesNotMatchRegularExpression('/[äöüÄÖÜß]/u', $text, 'Deutsches Original: ' . $text);
        }
    }

    private function formTexts(string $module): array
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/../' . $module . '/form.json'), true);
        $texts = [];
        array_walk_recursive($form, function (mixed $value, int|string $key) use (&$texts): void
        {
            if (in_array($key, ['caption', 'confirm'], true) && $value !== '') {
                $texts[] = $value;
            }
        });
        return $texts;
    }

    //Direkt übersetzte Texte sowie die Beschriftungen aus den Konstanten KEYS und STATES
    private function codeTexts(string $module): array
    {
        $code = (string) file_get_contents(__DIR__ . '/../' . $module . '/module.php');
        preg_match_all("/(?:Translate|setPairingInfo)\\('([^']+)'\\)/", $code, $matches);
        $texts = $matches[1];
        preg_match_all('/const (?:KEYS|STATES) = \\[(.*?)\\];/s', $code, $lists);
        foreach ($lists[1] as $list) {
            preg_match_all("/=> '([^']+)'/", $list, $matches);
            $texts = array_merge($texts, $matches[1]);
        }
        return $texts;
    }
}
