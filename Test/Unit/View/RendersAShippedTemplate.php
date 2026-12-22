<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use Hyva\Theme\ViewModel\HyvaCsp;

/**
 * Runs one shipped .phtml with the three variables Magento and Hyva give it and returns what it prints.
 *
 * The block is a stub of the INSTALLED core's class, so a template that calls a method that core does not have fails
 * here with an Error, as it would on a store.
 */
trait RendersAShippedTemplate
{
    /**
     * @param string $template path below view/frontend/templates
     * @param object $block
     * @param array<class-string, object> $viewModelMap view models the template asks for, HyvaCsp excepted
     */
    private function renderTemplate(string $template, object $block, array $viewModelMap = []): string
    {
        $path = dirname(__DIR__, 3) . '/view/frontend/templates/' . $template;
        self::assertFileExists($path);

        $viewModelMap[HyvaCsp::class] = $this->createStub(HyvaCsp::class);
        $viewModels = new class ($viewModelMap) {
            /**
             * @param array<class-string, object> $map
             */
            public function __construct(private readonly array $map)
            {
            }

            public function require(string $class): object
            {
                return $this->map[$class] ?? throw new \LogicException('no view model given for ' . $class);
            }
        };

        ob_start();
        try {
            (static function () use ($path, $block, $viewModels): void {
                $escaper = self::plainEscaper();
                // phpcs:ignore Magento2.Security.IncludeFile -- the subject of the test is this file
                include $path;
            })();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /** Magento's Escaper needs the object manager; these are the four methods the templates call. */
    private static function plainEscaper(): object
    {
        return new class {
            public function escapeHtml(mixed $value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
            }

            public function escapeHtmlAttr(mixed $value): string
            {
                return $this->escapeHtml($value);
            }

            public function escapeUrl(mixed $value): string
            {
                return $this->escapeHtml($value);
            }

            public function escapeJs(mixed $value): string
            {
                return substr(
                    json_encode(
                        (string) $value,
                        JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                    ),
                    1,
                    -1
                );
            }
        };
    }
}
