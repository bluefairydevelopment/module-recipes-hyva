<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * text-gray-400 IS 2.60:1 ON WHITE, AND IT WAS CARRYING THINGS THAT MATTER.
 *
 * Hyva leaves Tailwind's default `gray` scale alone, so these are the real values:
 * gray-400 is #9ca3af (2.60:1 on white, 2.48:1 on the bg-gray-50 review card), gray-500 is
 * #6b7280 (4.83:1) and gray-600 is #4b5563 (7.0:1). Text owes 4.5:1 under WCAG 1.4.3 and a
 * non-text element that conveys meaning - the whole content of an icon-only button - owes
 * 3:1 under 1.4.11.
 *
 * gray-400 was on the review date, on the affiliate-commission disclosure (the FTC-facing
 * line, and the least readable text on the page), and on four icon-only buttons: the drawer's
 * close, the listing's search, remove-ingredient and remove-step. The Luma side's one muted
 * colour is #575757 at 7.23:1, so the estate standard was never in doubt.
 *
 * RED IS HELD TOO: red-500 is #ef4444, 3.76:1 on white, and it was on every error message of the
 * review form. red-700 is 6.47:1.
 *
 * AND THE SHARE BUTTONS' OWN COLOURS, which are hex values, so their ratio against the white label
 * is computed: Twitter's light blue was 2.83:1.
 *
 * THE EXEMPTION, AND IT IS NARROW. A decorative graphic marked aria-hidden conveys nothing -
 * the unfilled star in a rating whose value is in the row's aria-label, the empty-state
 * illustration beside its own text message - so neither 1.4.3 nor 1.4.11 applies to it. An
 * `<svg>` carrying `aria-hidden="true"` is therefore allowed a light tone and NOTHING ELSE
 * is. The exempted set is pinned below by name, so a new exemption cannot appear quietly.
 *
 * @coversNothing
 */
#[CoversNothing]
class NoTextOrControlIsPaintedBelowTheContrastFloorTest extends TestCase
{
    use ReadsTheShippedTemplates;

    /**
     * Foreground utilities below the floor on a white or near-white surface.
     *
     * The whole 100-400 band, not only the one occurrence that was wrong: gray-300 is 1.94:1
     * and gray-200 is 1.47:1, so a rule that named only 400 would wave through anything
     * worse. Every neutral scale Tailwind ships, because swapping `gray` for `zinc` is a
     * one-word change that must not reopen this.
     */
    private const BELOW_THE_FLOOR = '/\btext-(?:gray|slate|zinc|neutral|stone)-(?:100|200|300|400)\b'
        . '|\btext-red-(?:50|100|200|300|400|500)\b/';

    /** Class-bearing elements examined when this floor was set: 262, out of 338 opening tags. */
    private const TAG_FLOOR = 240;

    /**
     * Every element painted below the floor that is not an aria-hidden decorative graphic.
     *
     * @return list<string> "tagname: attribute text", empty when clean
     */
    private static function offenders(string $markup): array
    {
        $offenders = [];

        foreach (self::openingTags($markup) as [$tag, $attributes]) {
            if (preg_match(self::BELOW_THE_FLOOR, $attributes) !== 1) {
                continue;
            }

            if ($tag === 'svg' && self::attribute($attributes, 'aria-hidden') === 'true') {
                continue;
            }

            $offenders[] = $tag . ': ' . trim(preg_replace('/\s+/', ' ', $attributes) ?? '');
        }

        return $offenders;
    }

    /**
     * Elements painted below the floor and exempted as decorative, so the exemption itself
     * has a denominator.
     *
     * @return list<string> "template: tagname"
     */
    private static function exempted(): array
    {
        $exempted = [];

        foreach (self::shippedTemplates() as $relative => $source) {
            foreach (self::openingTags(self::scannableMarkup($source)) as [$tag, $attributes]) {
                if (preg_match(self::BELOW_THE_FLOOR, $attributes) !== 1) {
                    continue;
                }
                if ($tag === 'svg' && self::attribute($attributes, 'aria-hidden') === 'true') {
                    $exempted[] = $relative . ': ' . $tag;
                }
            }
        }

        sort($exempted);

        return $exempted;
    }

    // ───────────────────────────────────────────────────────────────── the rule

    public function testNoTextBearingOrInteractiveElementIsPaintedBelowTheFloor(): void
    {
        $templates = self::shippedTemplates();
        $examined  = 0;
        $offenders = [];

        foreach ($templates as $relative => $source) {
            $markup = self::scannableMarkup($source);

            foreach (self::openingTags($markup) as [, $attributes]) {
                if (self::attribute($attributes, 'class') !== null) {
                    $examined++;
                }
            }

            foreach (self::offenders($markup) as $offender) {
                $offenders[] = $relative . ' -> ' . $offender;
            }
        }

        // THE DENOMINATOR. This is an assertion of absence, and absence is free over nothing.
        self::assertGreaterThanOrEqual(
            self::TAG_FLOOR,
            $examined,
            sprintf(
                'only %d class-bearing elements were examined across %d templates, where there '
                . 'were 262 when this floor was set. A shrunken search space reads exactly like '
                . 'a clean one',
                $examined,
                count($templates)
            )
        );

        self::assertSame(
            [],
            $offenders,
            sprintf(
                "these elements carry text or are interactive and are painted at 2.60:1 or "
                . "worse:\n  %s\nUse text-gray-500 (4.83:1) for text and text-gray-600 (7.0:1) "
                . 'for an icon-only control; text-red-700 (6.47:1) for an error.',
                implode("\n  ", $offenders)
            )
        );
    }

    /**
     * THE EXEMPTED SET, PINNED. Two decorative graphics, and no more. If this list grows, a
     * new element has been waved through on the strength of an aria-hidden that may or may not
     * be honest - which is the shape by which an exemption eats a rule.
     */
    public function testOnlyTheTwoKnownDecorativeGraphicsAreExempt(): void
    {
        self::assertSame(
            [
                'recipe/list.phtml: svg',
                'recipe/reviews.phtml: svg',
            ],
            self::exempted(),
            'the set of light-toned elements exempted as decorative has changed'
        );
    }

    // ───────────────────────────────────────────────────────── the share buttons

    /** WCAG 2.x contrast of white on this colour. */
    private static function contrastWithWhite(string $hex): float
    {
        $luminance = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $channel = hexdec(substr($hex, 2 * $i, 2)) / 255;
            $luminance += $weight * ($channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4);
        }

        return 1.05 / ($luminance + 0.05);
    }

    public function testEveryShareButtonColourCarriesItsWhiteLabel(): void
    {
        $source = self::shippedTemplates()['recipe/share.phtml'];
        preg_match_all('/\b(?:bg|from|via|to)-\[#([0-9A-Fa-f]{6})\]/', $source, $m);

        // Facebook, Twitter and Pinterest at rest and on hover, and three gradient stops for each state of Instagram.
        self::assertCount(12, $m[1], 'the share button colours have changed; retarget this case');
        foreach ($m[1] as $hex) {
            self::assertGreaterThanOrEqual(4.5, self::contrastWithWhite($hex), '#' . $hex . ' behind white text');
        }
        self::assertStringNotContainsString('hover:opacity', $source, 'a see-through button loses contrast');
    }

    public function testTheContrastFormulaGivesTheKnownRatios(): void
    {
        self::assertEqualsWithDelta(21.0, self::contrastWithWhite('000000'), 0.01);
        self::assertEqualsWithDelta(1.0, self::contrastWithWhite('FFFFFF'), 0.01);
        self::assertEqualsWithDelta(2.83, self::contrastWithWhite('1DA1F2'), 0.01);
    }

    // ───────────────────────────────────────────────────────────────── controls

    /**
     * THE PREDICATE HAS TO CATCH A PLANTED SPECIMEN, over the real file-level path.
     *
     * The unmodified template is asserted clean first, so the red is attributable to the
     * specimen and not to something the template already carried.
     *
     * @param string $specimen
     * @dataProvider plantedSpecimens
     */
    #[DataProvider('plantedSpecimens')]
    public function testEachPlantedSpecimenIsCaught(string $specimen): void
    {
        $clean = self::shippedTemplates()['recipe/steps.phtml'];

        self::assertSame(
            [],
            self::offenders(self::scannableMarkup($clean)),
            'recipe/steps.phtml is not clean, so it cannot be the baseline for a specimen'
        );

        $planted = self::scannableMarkup($clean . "\n" . $specimen . "\n");

        self::assertCount(
            1,
            self::offenders($planted),
            'positive control: the sweep did not catch ' . $specimen
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plantedSpecimens(): array
    {
        return [
            'muted body text'        => ['<p class="text-sm text-gray-400">A date</p>'],
            'a lighter paragraph'    => ['<p class="text-gray-300">A disclosure</p>'],
            'an icon-only button'    => ['<button type="button" class="p-1 text-gray-400"></button>'],
            'a link'                 => ['<a href="/x" class="text-gray-400">More</a>'],
            'a span in another scale' => ['<span class="text-zinc-400">Muted</span>'],
            'an error in red'        => ['<p class="mt-1 text-xs text-red-500">Required</p>'],
            'a non-hidden svg'       => ['<svg class="h-4 w-4 text-gray-400" role="img"></svg>'],
            'a conditional class'    => ['<span class="<?= $n ? \'text-gray-700\' : \'text-gray-400\' ?>">x</span>'],
        ];
    }

    /**
     * AND IT MUST NOT FLAG WHAT IS FINE. A predicate that matched every element would pass
     * the control above and send correct markup into a pointless repaint.
     *
     * @param string $innocent
     * @dataProvider innocentMarkup
     */
    #[DataProvider('innocentMarkup')]
    public function testThePredicateLeavesAcceptableMarkupAlone(string $innocent): void
    {
        self::assertSame(
            [],
            self::offenders(self::scannableMarkup($innocent)),
            'negative control: ' . $innocent . ' must not be flagged'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function innocentMarkup(): array
    {
        return [
            'muted text at the floor'   => ['<p class="text-gray-500">A date</p>'],
            'an icon button above it'   => ['<button type="button" class="text-gray-600"></button>'],
            'an error at the floor'     => ['<p class="text-red-700">Required</p>'],
            'ordinary body text'        => ['<p class="text-gray-700">Body</p>'],
            'a decorative light svg'    => ['<svg class="text-gray-200" aria-hidden="true"></svg>'],
            'a light BACKGROUND'        => ['<div class="bg-gray-200 text-gray-900">x</div>'],
            'a light border'            => ['<div class="border-gray-200 text-gray-800">x</div>'],
            'a light divider'           => ['<ul class="divide-gray-100 text-gray-700"></ul>'],
        ];
    }
}
