<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Hyva shows a message for window.dispatchMessages() and for nothing else: the `notification` event these templates
 * dispatched has no listener. Its message area renders the text as HTML, so the text is escaped first.
 *
 * What the shopper then sees is checked in the browser (Test/Playwright/specs/30-hyva-shopper-sees.spec.js).
 */
#[CoversNothing]
class EveryMessageReachesTheHyvaMessageAreaTest extends TestCase
{
    use ReadsTheShippedTemplates;

    /** The one way a template may show a message. */
    private const NOTIFY = '/notify\(message, type\) \{\s*'
        . 'const holder = document\.createElement\(\'div\'\);\s*'
        . 'holder\.textContent = message;\s*'
        . 'window\.dispatchMessages\(\[\{ type: type, text: holder\.innerHTML \}\]\);\s*\}/';

    /** @return list<string> */
    private static function problems(string $source): array
    {
        $problems = [];
        if (preg_match('/CustomEvent\(\s*[\'"]notification[\'"]/', $source) === 1) {
            $problems[] = 'dispatches the notification event, which nothing listens to';
        }
        $calls = substr_count($source, 'dispatchMessages(');
        if ($calls !== (int) preg_match_all(self::NOTIFY, $source)) {
            $problems[] = 'calls dispatchMessages() outside notify(), which escapes the text';
        }

        return $problems;
    }

    public function testEveryMessageGoesThroughTheEscapingHelper(): void
    {
        $withMessages = [];
        foreach (self::shippedTemplates() as $relative => $source) {
            self::assertSame([], self::problems($source), $relative);
            if (preg_match(self::NOTIFY, $source) === 1) {
                $withMessages[] = $relative;
            }
        }

        self::assertSame(
            ['recipe/ingredients.phtml', 'recipe/reviews.phtml', 'recipe/share.phtml'],
            $withMessages,
            'the templates that show messages'
        );
    }

    public function testThePredicateSeesBothMistakes(): void
    {
        self::assertCount(1, self::problems("window.dispatchEvent(new CustomEvent('notification', {}));"));
        self::assertCount(1, self::problems('window.dispatchMessages([{ type: "error", text: data.message }]);'));
        self::assertSame([], self::problems("window.dispatchEvent(new CustomEvent('open-affiliate-drawer'));"));
    }

    public function testAddToCartReadsTheKeysTheControllerAnswersWith(): void
    {
        $source = self::shippedTemplates()['recipe/ingredients.phtml'];

        self::assertStringNotContainsString('data.success', $source, 'the add-to-cart controller never answers it');
        foreach (['data.error', 'data.message', 'data.added', 'data.skipped', 'item.name', 'item.reason'] as $read) {
            self::assertStringContainsString($read, $source);
        }

        $controller = self::addToCartController();
        foreach (['error', 'message', 'added', 'skipped', 'name', 'reason'] as $key) {
            self::assertMatchesRegularExpression('/\'' . $key . '\'\s*=>/', $controller, 'the installed core answers ' . $key);
        }
    }

    public function testAnAddShowsTheTickAndReloadsTheMinicart(): void
    {
        self::assertMatchesRegularExpression(
            '/if \(added\.length\) \{\s*this\.success = true;[^}]*'
            . 'window\.dispatchEvent\(new CustomEvent\(\'reload-customer-section-data\'\)\);\s*\}/',
            self::shippedTemplates()['recipe/ingredients.phtml']
        );
    }

    public function testTheFormKeyIsReadWhenTheButtonIsClicked(): void
    {
        $source = self::shippedTemplates()['recipe/ingredients.phtml'];

        self::assertMatchesRegularExpression(
            '/async addStoreIngredients\(\) \{[\s\S]*?form_key: hyva\.getFormKey\(\),[\s\S]*?await fetch\(/',
            $source
        );
        self::assertStringNotContainsString(
            'input[name="form_key"]',
            $source,
            'on a page from the full page cache that input holds another visitor\'s key when Alpine starts'
        );
    }

    private static function addToCartController(): string
    {
        $magento = getenv('MAGENTO_ROOT') ?: '';
        self::assertNotSame('', $magento, 'MAGENTO_ROOT is not set, so the installed core cannot be found');
        $path = $magento . '/vendor/bluefairy/module-recipes/Controller/Ajax/AddToCart.php';
        self::assertFileExists($path, 'bluefairy/module-recipes is a hard require of this package');

        return (string) file_get_contents($path);
    }
}
