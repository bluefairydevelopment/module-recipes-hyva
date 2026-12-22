<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use BlueFairy\Recipes\Api\Data\RecipeInterface;
use BlueFairy\Recipes\Block\Recipe\Share;
use BlueFairy\RecipesHyva\ViewModel\RecipeUrl;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The share row hands out the recipe's canonical URL. It used to build one from the current request, which names the
 * route behind the URL rewrite, and every shared link answered 404.
 */
#[CoversNothing]
class TheShareRowSharesTheRecipesAddressTest extends TestCase
{
    use ReadsTheShippedTemplates;
    use RendersAShippedTemplate;

    private const CANONICAL = 'https://shop.example/recipes/cookies.html';
    private const FROM_THE_REQUEST = 'https://shop.example/recipes/index/view/url_key/cookies/';

    private function render(?RecipeInterface $recipe): string
    {
        $block = $this->createStub(Share::class);
        $block->method('isSocialShareEnabled')->willReturn(true);
        $block->method('getRecipe')->willReturn($recipe);
        $block->method('getUrl')->willReturn(self::FROM_THE_REQUEST);
        $block->method('getRecipeThumbnailUrl')->willReturn('https://shop.example/media/c.png');
        $block->method('getPlatforms')->willReturnCallback(
            static fn (string $url): array => [
                ['name' => 'facebook', 'label' => 'Share on Facebook', 'type' => 'link', 'url' => 'https://f.example/?u=' . $url],
                ['name' => 'instagram', 'label' => 'Copy link', 'type' => 'copy', 'url' => $url],
            ]
        );

        $recipeUrl = $this->createStub(RecipeUrl::class);
        $recipeUrl->method('getCanonicalUrl')->willReturn(self::CANONICAL);

        return $this->renderTemplate('recipe/share.phtml', $block, [RecipeUrl::class => $recipeUrl]);
    }

    private function renderWithARecipe(): string
    {
        $recipe = $this->createStub(RecipeInterface::class);
        $recipe->method('getTitle')->willReturn('Cookies');

        return $this->render($recipe);
    }

    public function testEveryWayOfSharingUsesTheCanonicalUrl(): void
    {
        $html = $this->renderWithARecipe();

        foreach (['pageUrl', 'copyUrl'] as $property) {
            self::assertSame(1, preg_match('/\b' . $property . ': ("[^"]*")/', $html, $m), $property . ' is not in the script');
            self::assertSame(self::CANONICAL, json_decode($m[1], true, 512, JSON_THROW_ON_ERROR), $property);
        }
        self::assertStringContainsString('href="https://f.example/?u=' . self::CANONICAL . '"', $html);
        self::assertStringNotContainsString('index/view', $html, 'the address of the route behind the rewrite');
    }

    public function testThereIsNothingToShareWithoutARecipe(): void
    {
        self::assertSame('', trim($this->render(null)));
    }

    public function testEveryShareControlHasAColouredFocusRing(): void
    {
        $examined = 0;
        foreach (self::openingTags($this->renderWithARecipe()) as [$tag, $attributes]) {
            if (!in_array($tag, ['a', 'button'], true)) {
                continue;
            }
            $examined++;
            self::assertMatchesRegularExpression(
                '/\bfocus:ring-(?!offset)[a-z]+-\d{3}\b/',
                (string) self::attribute($attributes, 'class'),
                'the browser outline is off and the ring that replaces it names no colour: ' . $attributes
            );
        }
        self::assertSame(3, $examined, 'the native share button, one link and one copy button');
    }

    public function testClosingTheShareSheetKeepsTheButton(): void
    {
        self::assertMatchesRegularExpression(
            "/catch \(e\) \{[^}]*e\.name === 'AbortError'\) \{\s*return;\s*\}[\s\S]*?this\.nativeShareSupported = false;/",
            self::shippedTemplates()['recipe/share.phtml'],
            'a shopper who closes the share sheet must not lose the Share button and the focus on it'
        );
    }

    public function testACopyThatCannotBeMadeIsReportedWithTheAddress(): void
    {
        $source = self::shippedTemplates()['recipe/share.phtml'];

        self::assertStringContainsString("notCopied.replace('%1', () => this.copyUrl), 'error'", $source);
        self::assertDoesNotMatchRegularExpression('/catch \(e\) \{\s*\}/', $source, 'a failure is swallowed');
        self::assertDoesNotMatchRegularExpression(
            '/if \(!navigator\.clipboard\) \{\s*return;/',
            $source,
            'without a clipboard the button does nothing and says nothing'
        );
    }
}
