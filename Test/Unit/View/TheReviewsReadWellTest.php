<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use BlueFairy\Recipes\Api\Data\RecipeInterface;
use BlueFairy\Recipes\Api\Data\ReviewInterface;
use BlueFairy\Recipes\Block\Recipe\View;
use BlueFairy\Recipes\Model\ResourceModel\Review\Collection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The reviews and the review form as rendered: the rating in words, the date in the store's format, headings in
 * order, and a form that says what is required and what became of the review.
 */
#[CoversNothing]
class TheReviewsReadWellTest extends TestCase
{
    use ReadsTheShippedTemplates;
    use RendersAShippedTemplate;

    private function render(): string
    {
        $review = $this->createStub(ReviewInterface::class);
        $review->method('getNickname')->willReturn('Ann');
        $review->method('getRating')->willReturn(4);
        $review->method('getSummary')->willReturn('Good');
        $review->method('getReviewText')->willReturn('Very good.');
        $review->method('getCreatedAt')->willReturn('2026-03-04 05:06:07');

        $collection = $this->createStub(Collection::class);
        $collection->method('count')->willReturn(1);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$review]));

        $recipe = $this->createStub(RecipeInterface::class);
        $recipe->method('getRecipeId')->willReturn(3);

        $block = $this->createStub(View::class);
        $block->method('getRecipe')->willReturn($recipe);
        $block->method('getApprovedReviews')->willReturn($collection);
        $block->method('getReviewSubmitUrl')->willReturn('https://shop.example/recipes/ajax/review/');
        $block->method('canReview')->willReturn(true);
        $block->method('getBlockHtml')->willReturn('');
        $block->method('formatDate')->willReturnCallback(
            static fn ($date = null, $format = null): string => $date === '2026-03-04 05:06:07'
                && $format === \IntlDateFormatter::MEDIUM ? 'Mar 4, 2026' : 'not the review date'
        );

        return $this->renderTemplate('recipe/reviews.phtml', $block);
    }

    public function testTheRatingIsVisibleTextAndTheStarsAreDecoration(): void
    {
        $html = $this->render();

        self::assertMatchesRegularExpression('/<span class="[^"]*text-gray-700">\s*4 out of 5\s*<\/span>/', $html);
        self::assertStringContainsString('<span class="flex" aria-hidden="true">', $html);
        self::assertStringNotContainsString('aria-label="4 out of 5"', $html, 'the rating would be announced twice');
    }

    public function testTheDateIsFormattedForTheStore(): void
    {
        $html = $this->render();

        self::assertStringContainsString('Mar 4, 2026', $html);
        self::assertStringNotContainsString('05:06:07', $html, 'the raw database value');
    }

    public function testNoHeadingLevelIsSkipped(): void
    {
        preg_match_all('/<h([1-6])\b/', $this->render(), $m);

        self::assertSame(['2', '3', '3'], $m[1], 'Reviews, one review summary, Write a Review');
    }

    public function testTheRatingSaysItIsRequiredAndNamesItsError(): void
    {
        $html = $this->render();

        self::assertMatchesRegularExpression(
            '/<legend\b[\s\S]*?<span class="sr-only">\(required\)<\/span>\s*<\/legend>/',
            $html
        );
        self::assertSame(1, preg_match('/<fieldset\b[^>]*aria-describedby="([^"]+)"/', $html, $m));
        self::assertMatchesRegularExpression(
            '/<p x-show="errors\.rating"[^>]*\bid="' . preg_quote($m[1], '/') . '"/',
            $html,
            'the fieldset is described by an element that does not hold the rating error'
        );
    }

    public function testTheSelectedRatingHasADarkRing(): void
    {
        $html = $this->render();

        self::assertSame(5, substr_count($html, 'peer-checked:ring-gray-900'), 'one per rating');
        self::assertStringNotContainsString('peer-checked:ring-yellow', $html);
    }

    public function testTheNicknameCanBeFilledInByTheBrowser(): void
    {
        self::assertMatchesRegularExpression(
            '/<input\b[^>]*name="nickname"[^>]*autocomplete="nickname"/',
            $this->render()
        );
    }

    public function testTheThankYouPanelSaysWhatTheControllerAnsweredAndTakesTheFocus(): void
    {
        $html = $this->render();

        self::assertStringNotContainsString(
            'pending approval',
            $html,
            'a store that approves reviews automatically publishes the review at once'
        );
        self::assertStringContainsString('this.thanksText = payload.message || this.messages.thanks;', $html);
        self::assertStringContainsString('this.$nextTick(() => this.$refs.thanks?.focus());', $html);
        self::assertMatchesRegularExpression(
            '/<template x-if="submitted">\s*<div\b[^>]*x-ref="thanks"\s+x-text="thanksText"\s+tabindex="-1"/',
            $html
        );
    }

    /** A disabled button loses the keyboard focus, and pressing Enter in a field must not send a second review. */
    public function testTheSubmitButtonKeepsTheFocusWhileTheReviewIsSent(): void
    {
        $html = $this->render();

        self::assertSame(1, preg_match('/<button\b[^>]*type="submit"[^>]*>/', $html, $m));
        self::assertDoesNotMatchRegularExpression('/\s:?disabled=/', $m[0]);
        self::assertStringContainsString(':aria-disabled="loading"', $m[0]);
        self::assertMatchesRegularExpression(
            '/async submitReview\(event\) \{\s*if \(this\.loading\) \{\s*return;/',
            $html
        );
    }
}
