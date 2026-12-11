<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The Hyvä recipe submission form asks only for what an approval keeps.
 *
 * Each ingredient row is serialised by the component's ingredientsJson() and posted as
 * ingredients_json. When a moderator approves the submission, the core's
 * Model/Submission/PromotesSubmissionToRecipe turns each row into an ingredient and reads
 * two keys, `measure` and `label`; it sets every ingredient's type itself and its affiliate
 * URL to nothing. This form also offered "Type" and "Affiliate URL" inputs, serialised as
 * `type` and `url`, so a shopper on a Hyvä store filled in two fields that were thrown away
 * without a word. The core removed the same two inputs from its Luma form in 1.4.0 and
 * holds that with its own test (EverySubmitInputIsReadTest); this is the Hyvä half.
 *
 * The promoter is read from the installed core, as TheGuidesAndTheResolverMatchTheCoreTemplatesTest
 * reads it: bluefairy/module-recipes is a hard require of this package.
 */
#[CoversNothing]
class TheSubmitFormOffersOnlyWhatApprovalReadsTest extends TestCase
{
    public function testEveryKeyTheFormSerialisesIsReadByTheApproval(): void
    {
        $keys = self::serialisedKeys();
        $promoter = self::promoter();

        // A floor: every assertion below is about the keys found, and an empty list - a renamed method, a changed
        // arrow function - would satisfy them all.
        self::assertGreaterThanOrEqual(2, count($keys), 'ingredientsJson() was not found or serialises nothing');

        $unread = array_values(array_filter($keys, static fn (string $k): bool => !self::reads($promoter, $k)));
        self::assertSame(
            [],
            $unread,
            'the submission form serialises these ingredient fields and the approval never reads them, so the '
            . 'shopper fills them in for nothing. Either read the value in PromotesSubmissionToRecipe or stop asking.'
        );
    }

    public function testEveryRowSetterWritesAKeyThatIsSerialised(): void
    {
        $component = self::component();
        $keys = self::serialisedKeys();

        preg_match_all('/this\.ingredients\[this\.index\]\.(\w+)\s*=/', $component, $m);
        self::assertNotEmpty($m[1], 'no ingredient row setter was found, so this check has no subject');

        $orphans = array_values(array_diff(array_unique($m[1]), $keys));
        self::assertSame(
            [],
            $orphans,
            'these row fields have a setter (so an input) but are never serialised: the value is dropped in the '
            . 'browser before it is even posted'
        );
    }

    public function testTheDiscardedInputsAreNoLongerOffered(): void
    {
        $component = self::component();

        foreach (['ingredient.type', 'ingredient.url', 'setIngredientType', 'setIngredientUrl'] as $needle) {
            self::assertStringNotContainsString(
                $needle,
                $component,
                'the Hyvä submission form still offers ' . $needle . ', and the approval still discards it'
            );
        }

        // Positive control: the two fields that ARE kept are still there, so the strings above are spelled the
        // way this template spells a row field.
        self::assertStringContainsString('ingredient.measure', $component);
        self::assertStringContainsString('ingredient.label', $component);
    }

    /**
     * THE PREDICATE HAS TO BE SEEN TO DISCRIMINATE. `url` - the removed affiliate URL - must still read as a key
     * the approval does not consume, and `label` as one it does; otherwise the sweep above passes whatever the
     * form sends.
     */
    public function testTheSweepCanTellAReadKeyFromAnUnreadOne(): void
    {
        $promoter = self::promoter();

        self::assertFalse(
            self::reads($promoter, 'url'),
            'the approval now reads a key called "url": either the affiliate URL is used, and this test is about the '
            . 'wrong thing, or the predicate no longer discriminates'
        );
        self::assertFalse(self::reads($promoter, 'type'), 'the approval now reads a key called "type"');
        self::assertTrue(self::reads($promoter, 'label'), 'positive control: the approval reads "label"');
        self::assertTrue(self::reads($promoter, 'measure'), 'positive control: the approval reads "measure"');
    }

    /**
     * The keys of the object ingredientsJson() builds per row: `measure: i.measure` gives "measure".
     *
     * @return list<string>
     */
    private static function serialisedKeys(): array
    {
        $component = self::component();
        self::assertSame(
            1,
            preg_match('/ingredientsJson\(\)\s*\{(.*?)\n\s*\},?\n/s', $component, $body),
            'ingredientsJson() is not in submit.phtml, so this check has no subject'
        );
        preg_match_all('/(\w+)\s*:\s*i\.\w+/', $body[1], $m);

        return array_values(array_unique($m[1]));
    }

    /** Whether the promoter reads $key out of a row: `$row['label']`. */
    private static function reads(string $promoter, string $key): bool
    {
        return preg_match('/\$row\[\s*([\'"])' . preg_quote($key, '/') . '\1\s*\]/', $promoter) === 1;
    }

    private static function component(): string
    {
        $path = dirname(__DIR__, 3) . '/view/frontend/templates/recipe/submit.phtml';
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private static function promoter(): string
    {
        $magento = getenv('MAGENTO_ROOT') ?: '';
        self::assertNotSame(
            '',
            $magento,
            'MAGENTO_ROOT is not set, so the installed core cannot be found. Run: '
            . 'MAGENTO_ROOT=/path/to/magento /path/to/magento/vendor/bin/phpunit -c phpunit.xml.dist'
        );
        $path = $magento . '/vendor/bluefairy/module-recipes/Model/Submission/PromotesSubmissionToRecipe.php';
        self::assertFileExists(
            $path,
            'the core\'s approval is not at ' . $path . '; bluefairy/module-recipes is a hard require of this package'
        );

        return (string) file_get_contents($path);
    }
}
