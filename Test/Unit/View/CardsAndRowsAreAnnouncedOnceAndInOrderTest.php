<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * What a screen reader hears on the cards and on the submission form's rows: each card's title once, no emoji
 * names, no skipped heading level, and a row number in every row label.
 */
#[CoversNothing]
class CardsAndRowsAreAnnouncedOnceAndInOrderTest extends TestCase
{
    use ReadsTheShippedTemplates;

    public function testAnImageInsideALinkDoesNotRepeatTheLinksText(): void
    {
        $examined = [];
        foreach (self::shippedTemplates() as $relative => $source) {
            preg_match_all('/<a\b[^>]*>([\s\S]*?)<\/a>/', self::scannableMarkup($source), $links);
            foreach ($links[1] as $content) {
                foreach (self::openingTags($content) as [$tag, $attributes]) {
                    if ($tag === 'img') {
                        $examined[] = $relative;
                        self::assertSame('', self::attribute($attributes, 'alt'), $relative . ': ' . $attributes);
                    }
                }
            }
        }

        self::assertSame(
            [
                'product/recipes-tab.phtml',
                'recipe/list.phtml',
                'recipe/view.phtml',
                'widget/featured.phtml',
                'writer/list.phtml',
                'writer/profile.phtml',
            ],
            $examined,
            'the templates with an image inside a link'
        );
    }

    public function testALinkOutOfTheTabOrderIsHiddenFromScreenReadersToo(): void
    {
        $examined = [];
        foreach (self::shippedTemplates() as $relative => $source) {
            foreach (self::openingTags(self::scannableMarkup($source)) as [$tag, $attributes]) {
                if ($tag === 'a' && self::attribute($attributes, 'tabindex') === '-1') {
                    $examined[] = $relative;
                    self::assertSame('true', self::attribute($attributes, 'aria-hidden'), $relative);
                }
            }
        }

        self::assertSame(['recipe/list.phtml', 'widget/featured.phtml', 'writer/profile.phtml'], $examined);
    }

    /** @return array{int, list<string>} emoji found, and those a screen reader would read */
    private static function emoji(string $markup): array
    {
        $entity = '/&#(?:9\d{3}|1\d{5});/';
        $spoken = (string) preg_replace('/<span\b[^>]*\baria-hidden="true"[^>]*>[^<]*<\/span>/', '', $markup);
        preg_match_all($entity, $spoken, $m);

        return [(int) preg_match_all($entity, $markup), $m[0]];
    }

    public function testNoEmojiIsReadAloud(): void
    {
        $examined = 0;
        foreach (self::shippedTemplates() as $relative => $source) {
            [$count, $spoken] = self::emoji(self::scannableMarkup($source));
            $examined += $count;
            self::assertSame([], $spoken, $relative);
        }

        // Three each on the listing, the recipe page, the widget and the writer profile, and the rating's star.
        self::assertGreaterThanOrEqual(13, $examined);
        self::assertSame([1, ['&#9201;']], self::emoji('<span>&#9201; Prep</span>'), 'a bare emoji must be seen');
    }

    public function testTheListingsCardsFollowThePageHeading(): void
    {
        preg_match_all('/<h([1-6])\b/', self::scannableMarkup(self::shippedTemplates()['recipe/list.phtml']), $m);

        self::assertSame(['2'], $m[1], 'the page heading is an h1, so a card title is an h2');
    }

    public function testTheMethodIsAnnouncedAsAList(): void
    {
        self::assertMatchesRegularExpression(
            '/<ol\b[^>]*\brole="list"/',
            self::scannableMarkup(self::shippedTemplates()['recipe/steps.phtml'])
        );
    }

    public function testEveryRowControlIsLabelledWithItsRowNumber(): void
    {
        $source = self::shippedTemplates()['recipe/submit.phtml'];
        preg_match_all('/<template x-for[\s\S]*?<\/template>/', self::scannableMarkup($source), $rows);
        self::assertCount(2, $rows[0], 'the ingredient rows and the step rows');

        $examined = 0;
        foreach (self::openingTags(implode("\n", $rows[0])) as [$tag, $attributes]) {
            if (!in_array($tag, ['input', 'textarea', 'button'], true)) {
                continue;
            }
            $examined++;
            $method = (string) self::attribute($attributes, ':aria-label');
            self::assertSame(
                1,
                preg_match(
                    '/\b' . preg_quote($method, '/') . '\(\) \{\s*return this\.rowLabels\.(\w+)'
                    . '\.replace\(\'%1\', this\.index \+ 1\);/',
                    $source,
                    $m
                ),
                'no row number in the label of <' . $tag . $attributes . '>'
            );
            self::assertMatchesRegularExpression(
                '/\b' . $m[1] . ':\s+\'<\?= \$escaper->escapeJs\(__\(\'[^\']*%1/',
                $source,
                $m[1] . ' has no place for the row number'
            );
        }
        self::assertSame(5, $examined, 'amount, name and remove; description and remove');
    }

    public function testRemovingARowMovesTheFocusToOneThatIsStillThere(): void
    {
        $source = self::shippedTemplates()['recipe/submit.phtml'];
        $expected = [
            'removeIngredient' => ['ingredients', 'ingredientRows', 'addIngredientButton'],
            'removeStep'       => ['steps', 'stepRows', 'addStepButton'],
        ];

        foreach ($expected as $method => [$list, $rows, $button]) {
            self::assertMatchesRegularExpression(
                '/' . $method . '\(\) \{\s*const index = this\.index;\s*this\.' . $list . '\.splice\(index, 1\);\s*'
                . 'this\.focusAfterRemoval\(this\.\$refs\.' . $rows . ', index, this\.\$refs\.' . $button . '\);/',
                $source
            );
            foreach ([$rows, $button] as $ref) {
                self::assertSame(1, substr_count($source, 'x-ref="' . $ref . '"'), $ref);
            }
        }
        self::assertSame(
            2,
            preg_match_all('/^\s+data-first-field$/m', $source),
            'one field per kind of row is marked as the one that takes the focus'
        );
    }

    public function testTheRemoveButtonsHaveAVisibleFocusRing(): void
    {
        $source = self::shippedTemplates()['recipe/submit.phtml'];

        self::assertSame(2, substr_count($source, 'focus:ring-red-600'));
        self::assertStringNotContainsString('focus:ring-red-400', $source);
    }
}
