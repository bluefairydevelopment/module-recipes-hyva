<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use RuntimeException;

/**
 * READING A .phtml AS MARKUP, for the sweeps that judge what a browser receives.
 *
 * Two problems, and getting either wrong makes a sweep report about the wrong subject.
 *
 * 1. A COMMENT IS NOT MARKUP. These templates carry long drafting notes that quote the very
 *    classes and directives they explain, so a sweep reading a file's prose as its subject
 *    accuses it of exactly what it says it fixed. Comments are removed with token_get_all(),
 *    which knows where a comment ends; a regex does not, and `?>` inside a `//` comment ends
 *    PHP mode, which is how a careless strip changes the meaning of the file.
 *
 * 2. PHP CODE IS PART OF THE ATTRIBUTE. A class is often completed by a short-echo tag
 *    (`class="h-4 w-4 <?= $n ? 'text-yellow-400' : 'text-gray-200' ?>"`), so stripping PHP
 *    outright drops the class from the search space and the sweep quietly stops covering the
 *    conditional cases - which are the ones most likely to be wrong. The code is kept and only
 *    its ANGLE BRACKETS are blanked, because `$review->getRating()` puts a `>` inside an
 *    opening tag and a tag scanner reading `[^>]*>` then ends the element early, losing the
 *    attributes after it. Blanking them leaves every class and id token intact.
 */
trait ReadsTheShippedTemplates
{
    /**
     * This package ships fourteen templates.
     *
     * A METHOD AND NOT A CONSTANT. A constant in a trait needs PHP 8.2, which this package's
     * constraint comfortably admits, but the Magento coding standard reports one as an ERROR
     * on sight - and a standard check is only useful at zero.
     */
    private static function shippedTemplateCount(): int
    {
        return 14;
    }

    /**
     * Every shipped template: path below view/frontend/templates => raw source.
     *
     * @return array<string, string>
     */
    protected static function shippedTemplates(): array
    {
        $dir = __DIR__ . '/../../../view/frontend/templates';

        if (!is_dir($dir)) {
            throw new RuntimeException($dir . ' is not there - this sweep has no subject');
        }

        $found = [];
        $walk  = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($walk as $file) {
            if ($file->isFile() && $file->getExtension() === 'phtml') {
                $relative = substr($file->getPathname(), strlen($dir) + 1);
                $found[$relative] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($found);

        // THROWN, not asserted. Every case built on this is an assertion about what it
        // returns, and they all pass over an empty list.
        if (count($found) < self::shippedTemplateCount()) {
            throw new RuntimeException(sprintf(
                'found %d templates where this package ships %d - retarget the discovery',
                count($found),
                self::shippedTemplateCount()
            ));
        }

        return $found;
    }

    /**
     * One template as scannable markup: comments gone, PHP kept, angle brackets inside PHP
     * blanked. See the class docblock for why each of the three.
     */
    protected static function scannableMarkup(string $source): string
    {
        $withoutComments = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $withoutComments .= $token[1];
                continue;
            }

            $withoutComments .= $token;
        }

        return (string) preg_replace_callback(
            '/<\?(?:php|=)?[\s\S]*?\?>/',
            static fn (array $m): string => str_replace(['<', '>'], ' ', $m[0]),
            $withoutComments
        );
    }

    /**
     * Every opening tag in the markup: [tag name (lowercase), the attribute text].
     *
     * @return list<array{string, string}>
     */
    protected static function openingTags(string $markup): array
    {
        preg_match_all('/<([a-z][a-z0-9]*)\b([^>]*)>/i', $markup, $matches, PREG_SET_ORDER);

        return array_map(
            static fn (array $m): array => [strtolower($m[1]), $m[2]],
            $matches
        );
    }

    /**
     * One attribute's value out of an attribute blob, or null when it is absent.
     */
    protected static function attribute(string $attributes, string $name): ?string
    {
        $found = preg_match(
            '/(?<![\w\-])' . preg_quote($name, '/') . '\s*=\s*"([^"]*)"/i',
            $attributes,
            $m
        );

        return $found === 1 ? $m[1] : null;
    }
}
