<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use BlueFairy\Recipes\Api\Data\StepInterface;
use BlueFairy\Recipes\Block\Recipe\View;
use BlueFairy\Recipes\Model\Nutrition;
use BlueFairy\Recipes\Model\ResourceModel\Nutrition\Collection as NutritionCollection;
use BlueFairy\Recipes\Model\ResourceModel\Step\Collection as StepCollection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The method and the nutrition table count the rows they loaded. getSize() would send a second query.
 */
#[CoversNothing]
class TheRecipePageCountsWhatItLoadedTest extends TestCase
{
    use RendersAShippedTemplate;

    public function testTheMethodIsShownWithoutACountQuery(): void
    {
        $step = $this->createStub(StepInterface::class);
        $step->method('getDescription')->willReturn('Whisk the eggs.');

        $steps = $this->createMock(StepCollection::class);
        $steps->expects($this->never())->method('getSize');
        $steps->method('count')->willReturn(1);
        $steps->method('getIterator')->willReturn(new \ArrayIterator([$step]));

        $block = $this->createStub(View::class);
        $block->method('getSteps')->willReturn($steps);

        self::assertStringContainsString('Whisk the eggs.', $this->renderTemplate('recipe/steps.phtml', $block));
    }

    public function testTheNutritionTableIsShownWithoutACountQuery(): void
    {
        $nutrition = $this->createStub(Nutrition::class);
        $nutrition->method('getCalories')->willReturn(250.0);

        $rows = $this->createMock(NutritionCollection::class);
        $rows->expects($this->never())->method('getSize');
        $rows->method('count')->willReturn(1);
        $rows->method('getFirstItem')->willReturn($nutrition);

        $block = $this->createStub(View::class);
        $block->method('getNutrition')->willReturn($rows);

        self::assertStringContainsString('250', $this->renderTemplate('recipe/nutrition.phtml', $block));
    }

    public function testNothingIsShownForARecipeWithNeither(): void
    {
        $steps = $this->createStub(StepCollection::class);
        $steps->method('count')->willReturn(0);
        $rows = $this->createStub(NutritionCollection::class);
        $rows->method('count')->willReturn(0);

        $block = $this->createStub(View::class);
        $block->method('getSteps')->willReturn($steps);
        $block->method('getNutrition')->willReturn($rows);

        self::assertSame('', trim($this->renderTemplate('recipe/steps.phtml', $block)));
        self::assertSame('', trim($this->renderTemplate('recipe/nutrition.phtml', $block)));
    }
}
