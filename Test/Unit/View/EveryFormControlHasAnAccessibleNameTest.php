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
 * THE SWEEP THE BASE PACKAGE SAID WAS RUNNING HERE, AND WAS NOT.
 *
 * Recipes/Test/Unit/View/EveryFormControlHasAnAccessibleNameTest.php says of this package that
 * it "left for its own repository, where the same sweep runs over its own templates". It did
 * not: there was no accessible-name sweep in this package at all, so the one claim in the
 * estate about this module's form labelling was a claim about a test that did not exist. (That
 * sentence is in the base package and is the coordinator's to correct; nothing here edits it.)
 *
 * WHAT IT ASKS, over all fourteen templates:
 *
 *  1. Every visible form control has an accessible name - a non-empty aria-label, an
 *     aria-labelledby, a <label for> pointing at it, an enclosing <label>, or, for a button,
 *     its own text content. WCAG 4.1.2.
 *  2. Every `<label for="x">` resolves to a control with `id="x"` IN THE SAME TEMPLATE. A
 *     `for` that resolves to nothing names nothing, and looks exactly like one that works.
 *  3. Every radio group has a group name: a <fieldset> with a <legend>, or an explicit
 *     role="radiogroup" with a name on it. WCAG 1.3.1. This is the gap the Luma twin had: the
 *     five rating radios each had their own label, so a per-control sweep passed straight over
 *     a group with no name at all.
 *
 * It reads the markup, not a rendered page, so it cannot see a name composed at runtime. What
 * it can see is the shape that has actually gone wrong in this estate twice.
 *
 * @coversNothing
 */
#[CoversNothing]
class EveryFormControlHasAnAccessibleNameTest extends TestCase
{
    use ReadsTheShippedTemplates;

    /** Elements that need a name. */
    private const CONTROLS = ['input', 'select', 'textarea', 'button'];

    /** Visible controls found when this floor was set: 31. */
    private const CONTROL_FLOOR = 26;

    /**
     * Controls in one template's markup with no accessible name.
     *
     * @return list<string>
     */
    private static function unnamedControls(string $markup): array
    {
        $labelled = self::labelledIds($markup);
        $unnamed  = [];

        foreach (self::openingTags($markup) as $index => [$tag, $attributes]) {
            if (!in_array($tag, self::CONTROLS, true)) {
                continue;
            }

            $type = strtolower((string) self::attribute($attributes, 'type'));
            if ($type === 'hidden') {
                continue;
            }

            if (self::hasAName($tag, $attributes, $labelled, $markup, $index)) {
                continue;
            }

            $unnamed[] = sprintf(
                '<%s%s> (%s)',
                $tag,
                $type !== '' ? ' type="' . $type . '"' : '',
                trim(preg_replace('/\s+/', ' ', mb_substr($attributes, 0, 120)) ?? '')
            );
        }

        return $unnamed;
    }

    /**
     * @param array<string, true> $labelled
     */
    private static function hasAName(
        string $tag,
        string $attributes,
        array $labelled,
        string $markup,
        int $index
    ): bool {
        $ariaLabel = self::attribute($attributes, 'aria-label');
        if ($ariaLabel !== null && trim($ariaLabel) !== '') {
            return true;
        }

        if (self::attribute($attributes, 'aria-labelledby') !== null) {
            return true;
        }

        $id = self::attribute($attributes, 'id');
        if ($id !== null && isset($labelled[self::normaliseId($id)])) {
            return true;
        }

        // A <label> wrapping the control, or - for a button - its own text content.
        if ($tag === 'button') {
            return self::buttonHasTextContent($markup, $index);
        }

        return self::isInsideALabel($markup, $index);
    }

    /** Every id some `<label for>` in this markup points at. @return array<string, true> */
    private static function labelledIds(string $markup): array
    {
        preg_match_all('/<label\b[^>]*\bfor\s*=\s*"([^"]*)"/i', $markup, $matches);

        $ids = [];
        foreach ($matches[1] as $for) {
            $ids[self::normaliseId($for)] = true;
        }

        return $ids;
    }

    /**
     * Ids are compared with whitespace collapsed, because many are completed by a short-echo
     * tag and both sides of the pair carry the same code with different indentation.
     */
    private static function normaliseId(string $value): string
    {
        return trim(preg_replace('/\s+/', '', $value) ?? '');
    }

    /** The text between this button's opening tag and its </button>. */
    private static function buttonHasTextContent(string $markup, int $index): bool
    {
        $tag = self::nthTagOffset($markup, $index);
        if ($tag === null) {
            return false;
        }

        $end = stripos($markup, '</button>', $tag);
        if ($end === false) {
            return false;
        }

        $inner = substr($markup, $tag, $end - $tag);
        // Drop nested tags and anything marked aria-hidden; what is left is the name.
        $inner = (string) preg_replace('/<svg\b[\s\S]*?<\/svg>/i', '', $inner);
        $inner = (string) preg_replace('/<[^>]*aria-hidden\s*=\s*"true"[^>]*>[\s\S]*?<\/[a-z]+>/i', '', $inner);
        $inner = (string) preg_replace('/<[^>]*>/', ' ', $inner);

        return trim($inner) !== '';
    }

    private static function isInsideALabel(string $markup, int $index): bool
    {
        $tag = self::nthTagOffset($markup, $index);
        if ($tag === null) {
            return false;
        }

        $before = substr($markup, 0, $tag);
        $open   = (int) preg_match_all('/<label\b/i', $before);
        $closed = (int) preg_match_all('/<\/label>/i', $before);

        return $open > $closed;
    }

    /** Byte offset just past the nth opening tag, or null. */
    private static function nthTagOffset(string $markup, int $index): ?int
    {
        if (preg_match_all('/<([a-z][a-z0-9]*)\b([^>]*)>/i', $markup, $m, PREG_OFFSET_CAPTURE) === false) {
            return null;
        }

        return isset($m[0][$index]) ? $m[0][$index][1] + strlen((string) $m[0][$index][0]) : null;
    }

    // ───────────────────────────────────────────────────────────── 1. every name

    public function testEveryVisibleFormControlHasAnAccessibleName(): void
    {
        $templates = self::shippedTemplates();
        $examined  = 0;
        $unnamed   = [];

        foreach ($templates as $relative => $source) {
            $markup = self::scannableMarkup($source);

            foreach (self::openingTags($markup) as [$tag, $attributes]) {
                if (in_array($tag, self::CONTROLS, true)
                    && strtolower((string) self::attribute($attributes, 'type')) !== 'hidden'
                ) {
                    $examined++;
                }
            }

            foreach (self::unnamedControls($markup) as $control) {
                $unnamed[] = $relative . ' -> ' . $control;
            }
        }

        // THE DENOMINATOR. "No unnamed controls" over nothing examined is not a result.
        self::assertGreaterThanOrEqual(
            self::CONTROL_FLOOR,
            $examined,
            sprintf(
                'only %d visible form controls were examined across %d templates, where there '
                . 'were 31 when this floor was set',
                $examined,
                count($templates)
            )
        );

        self::assertSame(
            [],
            $unnamed,
            "these controls are announced with no name at all:\n  " . implode("\n  ", $unnamed)
        );
    }

    // ────────────────────────────────────────────── 2. every `for` resolves

    public function testEveryLabelForResolvesToAControlInTheSameTemplate(): void
    {
        $templates = self::shippedTemplates();
        $examined  = 0;
        $dangling  = [];

        foreach ($templates as $relative => $source) {
            $markup = self::scannableMarkup($source);

            $ids = [];
            foreach (self::openingTags($markup) as [$tag, $attributes]) {
                $id = self::attribute($attributes, 'id');
                if ($id !== null && in_array($tag, self::CONTROLS, true)) {
                    $ids[self::normaliseId($id)] = $tag;
                }
            }

            preg_match_all('/<label\b[^>]*\bfor\s*=\s*"([^"]*)"/i', $markup, $matches);
            foreach ($matches[1] as $for) {
                $examined++;
                if (!isset($ids[self::normaliseId($for)])) {
                    $dangling[] = $relative . ': for="' . trim($for) . '"';
                }
            }
        }

        // Thirteen `<label for>` across the package when this floor was set.
        self::assertGreaterThanOrEqual(
            10,
            $examined,
            'only ' . $examined . ' <label for> attributes were examined, where there were 13'
        );

        self::assertSame(
            [],
            $dangling,
            'a `for` that resolves to nothing names nothing, and reads exactly like one that '
            . 'works: ' . implode(', ', $dangling)
        );
    }

    // ───────────────────────────────────────────── 3. every radio group named

    /**
     * The rating radios are the only radio group in the package, and a group with no name is
     * the exact gap the Luma twin had: five correctly labelled controls under nothing.
     */
    public function testEveryRadioGroupCarriesAGroupName(): void
    {
        $templates = self::shippedTemplates();
        $groups    = [];
        $problems  = [];

        foreach ($templates as $relative => $source) {
            $markup = self::scannableMarkup($source);

            $names = [];
            foreach (self::openingTags($markup) as [$tag, $attributes]) {
                if ($tag === 'input'
                    && strtolower((string) self::attribute($attributes, 'type')) === 'radio'
                ) {
                    $names[self::normaliseId((string) self::attribute($attributes, 'name'))] = true;
                }
                if ($tag === 'button' && self::attribute($attributes, 'role') === 'radio') {
                    $problems[] = $relative . ': a <button role="radio"> gives the group five tab '
                        . 'stops and submits nothing without JavaScript; use real radios';
                }
            }

            foreach (array_keys($names) as $name) {
                $groups[] = $relative . ':' . $name;

                $hasFieldsetWithLegend = preg_match('/<fieldset\b[\s\S]*?<legend\b/i', $markup) === 1;
                $hasNamedRadiogroup = preg_match(
                    '/role\s*=\s*"radiogroup"[^>]*aria-label(?:ledby)?\s*=\s*"[^"]+"/i',
                    $markup
                ) === 1;

                if (!$hasFieldsetWithLegend && !$hasNamedRadiogroup) {
                    $problems[] = $relative . ': the "' . $name . '" radio group has no group '
                        . 'name - no fieldset/legend and no named role="radiogroup"';
                }
            }
        }

        // ASSERT THE EMPTY CASE EXPLICITLY. If this package ever stops shipping a radio group
        // the loop body never runs, and a case that asserts nothing is counted by the gate as
        // "1 case with 0 assertions" while reading like a pass.
        self::assertSame(
            ['recipe/reviews.phtml:rating'],
            $groups,
            'the set of radio groups in this package has changed; retarget this case'
        );
        self::assertSame([], $problems, implode('; ', $problems));
    }

    // ───────────────────────────────────────────────────────────────── controls

    /**
     * EACH PREDICATE AGAINST A PLANTED SPECIMEN. All three cases above assert an absence, and
     * an absence over a regex that matches nothing is indistinguishable from a clean sweep.
     *
     * @param string $specimen
     * @param int    $expected
     * @dataProvider unnamedSpecimens
     */
    #[DataProvider('unnamedSpecimens')]
    public function testThePredicateCatchesAnUnnamedControl(string $specimen, int $expected): void
    {
        $clean = self::shippedTemplates()['recipe/steps.phtml'];

        self::assertSame(
            [],
            self::unnamedControls(self::scannableMarkup($clean)),
            'recipe/steps.phtml is not clean, so it cannot be the baseline for a specimen'
        );

        self::assertCount(
            $expected,
            self::unnamedControls(self::scannableMarkup($clean . "\n" . $specimen . "\n")),
            'positive control: ' . $specimen
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function unnamedSpecimens(): array
    {
        return [
            'a bare text input'        => ['<input type="text" name="x"/>', 1],
            'an empty aria-label'      => ['<input type="text" aria-label="  "/>', 1],
            'an icon-only button'      => ['<button type="button"><svg aria-hidden="true"></svg></button>', 1],
            'a button of hidden spans' => ['<button type="button"><span aria-hidden="true">x</span></button>', 1],
            'a select with no label'   => ['<select name="s"><option>a</option></select>', 1],
            'a textarea with no label' => ['<textarea name="t"></textarea>', 1],
            'a label pointing elsewhere' => ['<label for="nope">A</label><input type="text" id="other"/>', 1],
            'two unnamed controls'     => ['<input type="text"/><textarea></textarea>', 2],
        ];
    }

    /**
     * AND IT MUST ACCEPT EVERY SHAPE THAT REALLY DOES NAME A CONTROL, or it pushes correct
     * markup into a needless rewrite and stops being trusted.
     *
     * @param string $specimen
     * @dataProvider namedSpecimens
     */
    #[DataProvider('namedSpecimens')]
    public function testThePredicateAcceptsEveryShapeThatNamesAControl(string $specimen): void
    {
        $clean = self::shippedTemplates()['recipe/steps.phtml'];

        self::assertSame(
            [],
            self::unnamedControls(self::scannableMarkup($clean . "\n" . $specimen . "\n")),
            'negative control: ' . $specimen . ' is named and must be left alone'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namedSpecimens(): array
    {
        return [
            'aria-label'        => ['<input type="text" aria-label="Amount"/>'],
            'aria-labelledby'   => ['<input type="text" aria-labelledby="h1"/>'],
            'a label for an id' => ['<label for="a1">Name</label><input type="text" id="a1"/>'],
            'an enclosing label' => ['<label>Name <input type="text"/></label>'],
            'a button with text' => ['<button type="button">Apply</button>'],
            'a button with icon and text' => ['<button type="button"><svg aria-hidden="true"></svg>Apply</button>'],
            'a hidden input'    => ['<input type="hidden" name="form_key" value="k"/>'],
            'a PHP-built id pair' => [
                '<label for="f_<?= $code ?>">T</label><input type="text" id="f_<?= $code ?>"/>',
            ],
        ];
    }
}
