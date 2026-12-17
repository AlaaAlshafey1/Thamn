<?php

namespace App\Services;

/**
 * Lightweight Arabic contextual glyph shaper & BiDi visual reorderer
 * for PHP GD imagettftext() rendering with TrueType fonts (e.g. Cairo).
 */
class ArabicShaper
{
    /**
     * Unicode Arabic Presentation Forms-B mapping:
     * char => [isolated, final, initial, medial]
     */
    private const FORMS = [
        'ء' => ["\u{FE80}", "\u{FE80}", null, null],
        'آ' => ["\u{FE81}", "\u{FE82}", null, null],
        'أ' => ["\u{FE83}", "\u{FE84}", null, null],
        'ؤ' => ["\u{FE85}", "\u{FE86}", null, null],
        'إ' => ["\u{FE87}", "\u{FE88}", null, null],
        'ئ' => ["\u{FE89}", "\u{FE8A}", "\u{FE8B}", "\u{FE8C}"],
        'ا' => ["\u{FE8D}", "\u{FE8E}", null, null],
        'ب' => ["\u{FE8F}", "\u{FE90}", "\u{FE91}", "\u{FE92}"],
        'ة' => ["\u{FE93}", "\u{FE94}", null, null],
        'ت' => ["\u{FE95}", "\u{FE96}", "\u{FE97}", "\u{FE98}"],
        'ث' => ["\u{FE99}", "\u{FE9A}", "\u{FE9B}", "\u{FE9C}"],
        'ج' => ["\u{FE9D}", "\u{FE9E}", "\u{FE9F}", "\u{FEA0}"],
        'ح' => ["\u{FEA1}", "\u{FEA2}", "\u{FEA3}", "\u{FEA4}"],
        'خ' => ["\u{FEA5}", "\u{FEA6}", "\u{FEA7}", "\u{FEA8}"],
        'د' => ["\u{FEA9}", "\u{FEAA}", null, null],
        'ذ' => ["\u{FEAB}", "\u{FEAC}", null, null],
        'ر' => ["\u{FEAD}", "\u{FEAE}", null, null],
        'ز' => ["\u{FEAF}", "\u{FEB0}", null, null],
        'س' => ["\u{FEB1}", "\u{FEB2}", "\u{FEB3}", "\u{FEB4}"],
        'ش' => ["\u{FEB5}", "\u{FEB6}", "\u{FEB7}", "\u{FEB8}"],
        'ص' => ["\u{FEB9}", "\u{FEBA}", "\u{FEBB}", "\u{FEBC}"],
        'ض' => ["\u{FEBD}", "\u{FEBE}", "\u{FEBF}", "\u{FEC0}"],
        'ط' => ["\u{FEC1}", "\u{FEC2}", "\u{FEC3}", "\u{FEC4}"],
        'ظ' => ["\u{FEC5}", "\u{FEC6}", "\u{FEC7}", "\u{FEC8}"],
        'ع' => ["\u{FEC9}", "\u{FECA}", "\u{FECB}", "\u{FECC}"],
        'غ' => ["\u{FECD}", "\u{FECE}", "\u{FECF}", "\u{FED0}"],
        'ف' => ["\u{FED1}", "\u{FED2}", "\u{FED3}", "\u{FED4}"],
        'ق' => ["\u{FED5}", "\u{FED6}", "\u{FED7}", "\u{FED8}"],
        'ك' => ["\u{FED9}", "\u{FEDA}", "\u{FEDB}", "\u{FEDC}"],
        'ل' => ["\u{FEDD}", "\u{FEDE}", "\u{FEDF}", "\u{FEE0}"],
        'م' => ["\u{FEE1}", "\u{FEE2}", "\u{FEE3}", "\u{FEE4}"],
        'ن' => ["\u{FEE5}", "\u{FEE6}", "\u{FEE7}", "\u{FEE8}"],
        'ه' => ["\u{FEE9}", "\u{FEEA}", "\u{FEEB}", "\u{FEEC}"],
        'و' => ["\u{FEED}", "\u{FEEE}", null, null],
        'ى' => ["\u{FEEF}", "\u{FEF0}", null, null],
        'ي' => ["\u{FEF1}", "\u{FEF2}", "\u{FEF3}", "\u{FEF4}"],
        'ـ' => ['ـ', 'ـ', 'ـ', 'ـ'],
    ];

    private const LAM_ALEF = [
        'آ' => ["\u{FEF5}", "\u{FEF6}"],
        'أ' => ["\u{FEF7}", "\u{FEF8}"],
        'إ' => ["\u{FEF9}", "\u{FEFA}"],
        'ا' => ["\u{FEFB}", "\u{FEFC}"],
    ];

    /**
     * Shape Arabic text and reorder visually for left-to-right GD rendering.
     */
    public static function shape(string $text): string
    {
        if (!preg_match('/\p{Arabic}/u', $text)) {
            return $text;
        }

        // Remove diacritics that break GD positioning
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text);

        // Split into tokens preserving spaces, Arabic runs, and LTR runs (Latin/numbers/punctuation)
        preg_match_all('/[\p{Arabic}]+|[A-Za-z0-9\/\.\-\_\+\:\#\@]+|\s+|[^\p{Arabic}A-Za-z0-9\s]+/u', $text, $matches);
        $tokens = $matches[0] ?? [$text];

        $shapedTokens = [];
        foreach ($tokens as $tok) {
            if (preg_match('/^\p{Arabic}+$/u', $tok)) {
                $shapedTokens[] = self::shapeArabicWord($tok);
            } else {
                // Keep LTR tokens (numbers, Latin words, dates) in normal reading order
                $shapedTokens[] = $tok;
            }
        }

        // Reverse token order for RTL line layout
        $reversed = array_reverse($shapedTokens);

        return implode('', $reversed);
    }

    private static function shapeArabicWord(string $word): string
    {
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
        $count = count($chars);
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            $ch = $chars[$i];
            if (!isset(self::FORMS[$ch])) {
                $out[] = $ch;
                continue;
            }

            $prev = $i > 0 ? $chars[$i - 1] : null;
            $next = $i < $count - 1 ? $chars[$i + 1] : null;

            $prevConnects = $prev !== null && isset(self::FORMS[$prev]) && self::FORMS[$prev][2] !== null;

            // Handle Lam-Alef ligatures
            if ($ch === 'ل' && $next !== null && isset(self::LAM_ALEF[$next])) {
                $out[] = $prevConnects ? self::LAM_ALEF[$next][1] : self::LAM_ALEF[$next][0];
                $i++; // consume Alef
                continue;
            }

            $nextConnects = $next !== null && isset(self::FORMS[$next]) && self::FORMS[$ch][2] !== null;

            $form = self::FORMS[$ch];
            if ($prevConnects && $nextConnects && $form[3] !== null) {
                $out[] = $form[3]; // medial
            } elseif ($prevConnects && $form[1] !== null) {
                $out[] = $form[1]; // final
            } elseif ($nextConnects && $form[2] !== null) {
                $out[] = $form[2]; // initial
            } else {
                $out[] = $form[0]; // isolated
            }
        }

        // Reverse glyph order for GD left-to-right drawing
        return implode('', array_reverse($out));
    }
}
