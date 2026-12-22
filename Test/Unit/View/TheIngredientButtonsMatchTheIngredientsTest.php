<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use BlueFairy\Recipes\Api\Data\IngredientInterface;
use BlueFairy\Recipes\Block\Recipe\View;
use BlueFairy\Recipes\Model\ResourceModel\Ingredient\Collection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "Add Store Ingredients to Cart" is offered only when an ingredient is linked to a store product, because those are
 * the only ones the add-to-cart controller can add.
 */
#[CoversNothing]
class TheIngredientButtonsMatchTheIngredientsTest extends TestCase
{
    use RendersAShippedTemplate;

    private const ADD = '@click="addStoreIngredients"';
    private const AFFILIATE = '@click="openAffiliateDrawer"';

    /**
     * @param list<array{0: string, 1: int|null, 2: string|null}> $rows type, product id, affiliate URL
     * @param bool $addButton
     * @param bool $affiliateButton
     * @dataProvider ingredientLists
     */
    #[DataProvider('ingredientLists')]
    public function testTheButtonsShown(array $rows, bool $addButton, bool $affiliateButton): void
    {
        $html = $this->render($rows);

        self::assertStringContainsString('Flour', $html, 'the list itself was not rendered');
        self::assertSame($addButton, str_contains($html, self::ADD), 'the add-to-cart button');
        self::assertSame($affiliateButton, str_contains($html, self::AFFILIATE), 'the affiliate button');
    }

    /** A disabled button loses the keyboard focus, and a second press must not add the ingredients twice. */
    public function testTheAddButtonKeepsTheFocusWhileTheIngredientsAreAdded(): void
    {
        $html = $this->render([['internal', 7, null]]);

        self::assertSame(1, preg_match('/<button\b[^>]*@click="addStoreIngredients"[^>]*>/', $html, $m));
        self::assertDoesNotMatchRegularExpression('/\s:?disabled=/', $m[0]);
        self::assertStringContainsString(':aria-disabled="loading"', $m[0]);
        self::assertStringContainsString(':aria-busy="loading"', $m[0]);
        self::assertStringContainsString(':class="addButtonClass"', $m[0]);
        self::assertMatchesRegularExpression(
            '/async addStoreIngredients\(\) \{\s*if \(this\.loading\) \{\s*return;/',
            $html
        );
    }

    /**
     * @param list<array{0: string, 1: int|null, 2: string|null}> $rows type, product id, affiliate URL
     */
    private function render(array $rows): string
    {
        $items = [];
        foreach ($rows as [$type, $productId, $affiliateUrl]) {
            $item = $this->createStub(IngredientInterface::class);
            $item->method('getType')->willReturn($type);
            $item->method('getProductId')->willReturn($productId);
            $item->method('getAffiliateUrl')->willReturn($affiliateUrl);
            $item->method('getLabel')->willReturn('Flour');
            $items[] = $item;
        }

        $collection = $this->createStub(Collection::class);
        $collection->method('count')->willReturn(count($items));
        $collection->method('getItems')->willReturn($items);

        $block = $this->createStub(View::class);
        $block->method('getIngredients')->willReturn($collection);
        $block->method('getUrl')->willReturn('https://shop.example/recipes/ajax/addtocart/');

        return $this->renderTemplate('recipe/ingredients.phtml', $block);
    }

    /**
     * @return array<string, array{list<array{0: string, 1: int|null, 2: string|null}>, bool, bool}>
     */
    public static function ingredientLists(): array
    {
        return [
            'nothing linked'            => [[['internal', null, null], ['internal', 0, null]], false, false],
            'one linked to a product'   => [[['internal', null, null], ['internal', 7, null]], true, false],
            'affiliate links only'      => [[['affiliate', null, 'https://a.example/']], false, true],
            'both, affiliate link first' => [
                [['affiliate', null, 'https://a.example/'], ['internal', 7, null]],
                true,
                true,
            ],
        ];
    }
}
