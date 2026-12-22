<?php

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Alpine shows an x-show element at no fixed time after the change, and a hidden element takes no focus. A script
 * that waited two ticks lost the focus in two of five runs. So it asks again until the element has the focus. The
 * browser specs show the result; this holds the source to it.
 */
class FocusWaitsForWhatAlpineShowsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function focusMoves(): array
    {
        return [
            'affiliate drawer' => ['affiliate-drawer.phtml', '(this.open ? this.$refs.closeBtn : document.activeElement)'],
            'platform links'   => ['share.phtml', "this.\$refs.platforms?.querySelector('a, button')"],
        ];
    }

    /**
     * @dataProvider focusMoves
     */
    #[DataProvider('focusMoves')]
    public function testTheFocusMoveIsRepeatedUntilTheElementIsShown(string $template, string $focus): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/view/frontend/templates/recipe/' . $template);
        $squeezed = (string) preg_replace('/\s+/', '', $source);
        $find = (string) preg_replace('/\s+/', '', $focus);

        self::assertSame(1, substr_count($squeezed, 'this.focusWhenShown(()=>' . $find . ');'));
        self::assertStringContainsString(
            'element?.focus();if(frames>0&&document.activeElement!==element){'
            . 'requestAnimationFrame(()=>this.focusWhenShown(find,frames-1));}',
            $squeezed
        );
    }
}
