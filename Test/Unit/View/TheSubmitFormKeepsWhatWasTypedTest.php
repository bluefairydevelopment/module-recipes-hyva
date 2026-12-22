<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A refused submission comes back filled in when the core keeps what was typed, and the form still renders with a
 * core that does not.
 */
#[CoversNothing]
class TheSubmitFormKeepsWhatWasTypedTest extends TestCase
{
    use RendersAShippedTemplate;

    private const INGREDIENTS = '[{"measure":"1/2 cup","label":"crème \"double\""}]';

    public function testEveryFieldAndRowIsInThePageAgain(): void
    {
        $page = $this->page($this->coreThatKeepsADraft([
            'title' => 'Tom & Jerry\'s "pie"',
            'short_description' => '</textarea><b>bold</b>',
            'prep_time' => '15',
            'cook_time' => '25',
            'servings_min' => '2',
            'servings_max' => '4',
            'ingredients_json' => self::INGREDIENTS,
            'steps_json' => '[{"description":"Whisk."}]',
            'photo' => true,
        ]));

        self::assertSame('Tom & Jerry\'s "pie"', $this->attribute($page, '//input[@name="title"]', 'value'));
        self::assertSame('</textarea><b>bold</b>', $page->evaluate('string(//textarea[@name="short_description"])'));
        self::assertSame('15', $this->attribute($page, '//input[@name="prep_time"]', 'value'));
        self::assertSame('25', $this->attribute($page, '//input[@name="cook_time"]', 'value'));
        self::assertSame('2', $this->attribute($page, '//input[@name="servings_min"]', 'value'));
        self::assertSame('4', $this->attribute($page, '//input[@name="servings_max"]', 'value'));
        self::assertSame(self::INGREDIENTS, $this->attribute($page, '//*[@x-data]', 'data-draft-ingredients'));
        self::assertSame('[{"description":"Whisk."}]', $this->attribute($page, '//*[@x-data]', 'data-draft-steps'));

        $note = (string) $page->evaluate('string(//*[@id="submit-thumbnail-note"])');
        self::assertStringContainsString('Please choose your photo again.', $note);
        self::assertStringContainsString('2 MB or smaller', $note);
        self::assertSame('2097152', $this->attribute($page, '//input[@name="thumbnail"]', 'data-max-bytes'));
    }

    public function testThePhotoIsNotMentionedWhenNoneWasChosen(): void
    {
        $page = $this->page($this->coreThatKeepsADraft([]));

        self::assertStringNotContainsString(
            'again',
            (string) $page->evaluate('string(//*[@id="submit-thumbnail-note"])')
        );
    }

    public function testTheFormIsEmptyWithACoreThatKeepsNothing(): void
    {
        $page = $this->page(new class {
            public function canSubmit(): bool
            {
                return true;
            }

            public function getSubmitUrl(): string
            {
                return 'https://shop.test/recipes/index/submit/';
            }

            public function getBlockHtml(string $name): string
            {
                return '';
            }
        });

        self::assertSame('', $this->attribute($page, '//input[@name="title"]', 'value'));
        self::assertSame('', $this->attribute($page, '//*[@x-data]', 'data-draft-ingredients'));
        self::assertSame('0', $this->attribute($page, '//input[@name="thumbnail"]', 'data-max-bytes'));
        self::assertSame(0.0, $page->evaluate('count(//*[@id="submit-thumbnail-note"])'));
    }

    /**
     * @param array<string, string|bool> $draft
     */
    private function coreThatKeepsADraft(array $draft): object
    {
        return new class ($draft) {
            /**
             * @param array<string, string|bool> $draft
             */
            public function __construct(private readonly array $draft)
            {
            }

            public function canSubmit(): bool
            {
                return true;
            }

            public function getSubmitUrl(): string
            {
                return 'https://shop.test/recipes/index/submit/';
            }

            public function getBlockHtml(string $name): string
            {
                return '';
            }

            /**
             * @return array<string, string|bool>
             */
            public function getDraft(): array
            {
                return $this->draft;
            }

            public function getPhotoLimitLabel(): string
            {
                return '2 MB';
            }

            public function getPhotoMaxBytes(): int
            {
                return 2097152;
            }
        };
    }

    private function page(object $block): \DOMXPath
    {
        $document = new \DOMDocument();
        // The parser does not know <template> and the attributes of Alpine; it reads them all the same.
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
        @$document->loadHTML('<?xml encoding="UTF-8">' . $this->renderTemplate('recipe/submit.phtml', $block));

        return new \DOMXPath($document);
    }

    private function attribute(\DOMXPath $page, string $path, string $name): string
    {
        $element = $page->query($path)?->item(0);
        self::assertInstanceOf(\DOMElement::class, $element, $path);

        return $element->getAttribute($name);
    }
}
