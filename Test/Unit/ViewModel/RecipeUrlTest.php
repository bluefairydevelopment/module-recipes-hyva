<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\ViewModel;

use BlueFairy\Recipes\Api\Data\RecipeInterface;
use BlueFairy\Recipes\Helper\Config;
use BlueFairy\Recipes\Model\UrlBuilder;
use BlueFairy\RecipesHyva\ViewModel\RecipeUrl;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use PHPUnit\Framework\TestCase;

/**
 * The installed core's real URL builder is used, not a stub of it: the view model relies on that class being there
 * and answering with the address the recipe's URL rewrite serves.
 */
class RecipeUrlTest extends TestCase
{
    public function testTheAddressIsTheRewrittenOneWithTheStoresRouteAndPostfix(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('getRecipeRoute')->willReturn('rezepte');
        $config->method('getUrlPostfix')->willReturn('.html');

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn ($path = null, $params = null): string => 'https://shop.example/' . ($params['_direct'] ?? $path)
        );

        $recipe = $this->createStub(RecipeInterface::class);
        $recipe->method('getUrlKey')->willReturn('cookies');

        $viewModel = new RecipeUrl(new UrlBuilder($config, $url));

        self::assertSame('https://shop.example/rezepte/cookies.html', $viewModel->getCanonicalUrl($recipe));
    }

    public function testHyvasRegistryAcceptsIt(): void
    {
        // ViewModelRegistry::require() throws for a class that is not an ArgumentInterface.
        self::assertInstanceOf(
            ArgumentInterface::class,
            new RecipeUrl($this->createStub(UrlBuilder::class))
        );
    }
}
