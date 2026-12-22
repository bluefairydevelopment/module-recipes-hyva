<?php

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Alpine shows an x-show element in the tick after the change, and a hidden element takes no focus. So a script
 * that moves the focus into one waits two ticks. The browser specs show the result; this holds the source to it.
 */
class FocusWaitsForWhatAlpineShowsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function focusMoves(): array
    {
        return [
            'affiliate drawer' => ['affiliate-drawer.phtml', '$refs.closeBtn?.focus()'],
            'platform links'   => ['share.phtml', "\$refs.platforms?.querySelector('a, button')?.focus()"],
        ];
    }

    /**
     * @dataProvider focusMoves
     */
    #[DataProvider('focusMoves')]
    public function testTheFocusMovesTwoTicksAfterTheChange(string $template, string $focus): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/view/frontend/templates/recipe/' . $template);
        $squeezed = (string) preg_replace('/\s+/', '', $source);
        $move = (string) preg_replace('/\s+/', '', 'this.' . $focus);

        self::assertSame(1, substr_count($squeezed, $move), 'the focus move is not where this test expects it');
        self::assertStringContainsString('this.$nextTick(()=>this.$nextTick(()=>' . $move . '))', $squeezed);
    }
}
