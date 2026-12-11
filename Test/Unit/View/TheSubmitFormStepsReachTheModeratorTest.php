<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The steps a shopper types on a Hyvä store reach the moderator who decides on them.
 *
 * The component's stepsJson() serialises each step row and posts it as steps_json. Two readers in the core take
 * it apart: the moderator's submission view (Block/Adminhtml/Submission/Content::getSteps) and the approval
 * (Model/Submission/PromotesSubmissionToRecipe). Both read a row's `description`. This form serialised the step
 * text as `instruction`, so the moderator saw "No steps were submitted." for a recipe that had a method, and
 * approved something they had not seen. The core's Luma form sends `description`; this is the Hyvä half.
 *
 * Both readers are read from the installed core, as TheSubmitFormOffersOnlyWhatApprovalReadsTest reads the
 * approval: bluefairy/module-recipes is a hard require of this package.
 */
#[CoversNothing]
class TheSubmitFormStepsReachTheModeratorTest extends TestCase
{
    public function testTheStepTextIsSerialisedAsDescription(): void
    {
        self::assertSame(
            ['description'],
            self::stepTextKeys(),
            'stepsJson() must send the step text as `description`, the key the moderator view and the approval read'
        );
    }

    public function testBothCoreReadersReadTheKeyTheFormSends(): void
    {
        $keys = self::stepTextKeys();
        self::assertNotSame([], $keys, 'stepsJson() serialises no step text, so this check has no subject');

        foreach (['Block/Adminhtml/Submission/Content.php' => 'the moderator view', 'Model/Submission/PromotesSubmissionToRecipe.php' => 'the approval'] as $file => $who) {
            $source = self::core($file);
            foreach ($keys as $key) {
                self::assertTrue(
                    self::reads($source, $key),
                    $who . ' (' . $file . ') never reads the step key `' . $key . '` that the Hyvä form sends'
                );
            }
        }
    }

    /**
     * THE PREDICATE HAS TO BE SEEN TO DISCRIMINATE: a key no reader takes must read as unread, and the one they
     * take as read, or the test above passes whatever the form sends.
     */
    public function testThePredicateCanTellAReadKeyFromAnUnreadOne(): void
    {
        $content = self::core('Block/Adminhtml/Submission/Content.php');

        self::assertTrue(self::reads($content, 'description'), 'positive control: the moderator view reads "description"');
        self::assertFalse(self::reads($content, 'sort_order'), 'negative control: the moderator view does not read "sort_order"');
        self::assertFalse(self::reads('$row[\'instruction\']', 'description'), 'negative control on a planted specimen');
    }

    /**
     * The keys of the object stepsJson() builds per row that carry the step's text: every key but sort_order.
     *
     * @return list<string>
     */
    private static function stepTextKeys(): array
    {
        $path = dirname(__DIR__, 3) . '/view/frontend/templates/recipe/submit.phtml';
        self::assertFileExists($path);
        self::assertSame(
            1,
            preg_match('/stepsJson\(\)\s*\{(.*?)\n\s*\},?\n/s', (string) file_get_contents($path), $body),
            'stepsJson() is not in submit.phtml, so this check has no subject'
        );
        preg_match_all('/(\w+)\s*:\s*(?:s\.\w+|i\s*\+\s*1)/', $body[1], $m);
        self::assertContains('sort_order', $m[1], 'CONTROL: the serialiser\'s sort_order key was not recognised');

        return array_values(array_diff(array_unique($m[1]), ['sort_order']));
    }

    /** Whether $source reads $key out of a row: `$row['description']`. */
    private static function reads(string $source, string $key): bool
    {
        return preg_match('/\$row\[\s*([\'"])' . preg_quote($key, '/') . '\1\s*\]/', $source) === 1;
    }

    private static function core(string $relative): string
    {
        $magento = getenv('MAGENTO_ROOT') ?: '';
        self::assertNotSame(
            '',
            $magento,
            'MAGENTO_ROOT is not set, so the installed core cannot be found. Run: '
            . 'MAGENTO_ROOT=/path/to/magento /path/to/magento/vendor/bin/phpunit -c phpunit.xml.dist'
        );
        $path = $magento . '/vendor/bluefairy/module-recipes/' . $relative;
        self::assertFileExists($path, 'the core\'s ' . $relative . ' is not installed at ' . $path);

        return (string) file_get_contents($path);
    }
}
