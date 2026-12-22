<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use BlueFairy\Recipes\Block\Writer\Profile;
use BlueFairy\Recipes\Model\Recipe;
use BlueFairy\Recipes\Model\ResourceModel\Recipe\Collection;
use BlueFairy\Recipes\Model\Writer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A recipe card on a writer's page shows the servings as every other card does.
 */
#[CoversNothing]
class TheWriterPageShowsTheServingsRangeTest extends TestCase
{
    use RendersAShippedTemplate;

    /**
     * @param int|null $max
     * @param string $expected
     * @dataProvider servings
     */
    #[DataProvider('servings')]
    public function testTheServings(?int $max, string $expected): void
    {
        $recipe = $this->createStub(Recipe::class);
        $recipe->method('getTitle')->willReturn('Soda Bread');
        $recipe->method('getUrlKey')->willReturn('soda-bread');
        $recipe->method('getServingsMin')->willReturn(4);
        $recipe->method('getServingsMax')->willReturn($max);

        $recipes = $this->createStub(Collection::class);
        $recipes->method('getSize')->willReturn(1);
        $recipes->method('getIterator')->willReturn(new \ArrayIterator([$recipe]));

        $writer = $this->createStub(Writer::class);
        $writer->method('getName')->willReturn('Ann');

        $block = $this->createStub(Profile::class);
        $block->method('getWriter')->willReturn($writer);
        $block->method('getRecipeCollection')->willReturn($recipes);
        $block->method('getRecipeUrl')->willReturn('https://shop.example/recipes/soda-bread');
        $block->method('getRecipeThumbnailUrl')->willReturn('https://shop.example/soda.jpg');

        self::assertStringContainsString($expected . '</span>', $this->renderTemplate('writer/profile.phtml', $block));
    }

    /**
     * @return array<string, array{int|null, string}>
     */
    public static function servings(): array
    {
        return [
            'a range'           => [6, 'Serves: 4–6'],
            'the same twice'    => [4, 'Serves: 4'],
            'no upper number'   => [null, 'Serves: 4'],
        ];
    }
}
