<?php
/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\ViewModel;

use BlueFairy\Recipes\Api\Data\RecipeInterface;
use BlueFairy\Recipes\Model\UrlBuilder;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The public address of a recipe, for templates whose block does not offer one.
 *
 * It comes from the core's own URL builder, which also writes the page's canonical link, so
 * the address a shopper shares is the one search engines are given.
 */
class RecipeUrl implements ArgumentInterface
{
    /**
     * @param UrlBuilder $urlBuilder
     */
    public function __construct(private readonly UrlBuilder $urlBuilder)
    {
    }

    /**
     * The recipe's canonical URL in the current store view.
     *
     * @param RecipeInterface $recipe
     */
    public function getCanonicalUrl(RecipeInterface $recipe): string
    {
        return $this->urlBuilder->getRecipeUrl($recipe);
    }
}
