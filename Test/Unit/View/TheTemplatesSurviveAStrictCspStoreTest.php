<?php

/**
 * Copyright © 2026 Blue Fairy Development. All rights reserved.
 */

declare(strict_types=1);

namespace BlueFairy\RecipesHyva\Test\Unit\View;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * WHAT A HYVA STORE WITH script-src ENFORCED DOES TO THESE TEMPLATES.
 *
 * The estate rule is that a Hyva change is tested on TWO Hyva stores - one plain
 * (`Hyva/default`) and one with CSP enforced (`Hyva/default-csp`, inline script and eval both
 * off) - and that a pass on one is not a pass. These templates had never been made CSP-safe,
 * and under enforcement the module's whole interactive surface was dead: not broken controls,
 * no controls, and no error anywhere to say so.
 *
 * TWO MECHANISMS, AND FIXING ONE WITHOUT THE OTHER FIXES NOTHING.
 *
 * 1. INLINE SCRIPT IS REFUSED unless it is registered with Hyva's CSP view model, which adds a
 *    sha256 hash of the block (full page cache on) or a nonce on the tag (cache off). Six
 *    inline <script> blocks were in these templates and not one was registered; a grep for
 *    csp|nonce|registerInline|HyvaCsp over the whole package returned nothing at all.
 *
 * 2. HYVA SWITCHES ALPINE TO THE CSP BUILD BY ITSELF. ThemeLibrariesConfig appends `-csp` to
 *    the Alpine version when `script-src` forbids eval. Read the build's evaluator and there
 *    is no ambiguity about what it accepts (alpine3-csp.js, generateEvaluator):
 *
 *        expression.split(".").reduce((scope, part) => {
 *            if (scope[part] === undefined) throwExpressionError(el, expression);
 *            return scope[part];
 *        }, completeScope)
 *
 *    A dotted path of names, walked down the scope. Nothing else: no call, no operator, no
 *    ternary, no bracket index, no object literal, no assignment. A function VALUE at the end
 *    of the path is then auto-invoked - by this build and by the plain one alike - which is
 *    what lets one set of markup be correct on both stores.
 *
 * MEASURED AGAINST HYVA'S OWN TWO THEMES, not assumed. magento2-default-theme has 46 `x-data`
 * values containing a call and 197 directives containing `?`, `&&`, `||`, `!` or `()` across
 * 309 templates. magento2-default-theme-csp has 3 and 9 across 320 - and the 3 are
 * `x-data="initPrice<?= id ?>"`, a PHP-interpolated bare name, while all 9 are the `x-for`
 * form described below. It carries 110 `Alpine.data()` registrations against the plain
 * theme's 42. The style is `x-data="initMessages"` plus `Alpine.data('initMessages', ...)` on
 * `alpine:init`, with named getters and methods in place of every expression.
 *
 * x-for IS THE ONE EXCEPTION AND IT IS A REAL ONE. x-for parses `(item, index) in expr`
 * itself and evaluates only `expr` (alpine3-csp.js: `parseForExpression`, then
 * `evaluateLater(el, iteratorNames.items)`), so the parenthesised alias list is never handed
 * to the evaluator. Hyva's CSP theme uses that exact form nine times. This sweep therefore
 * judges an `x-for` on the text after ` in ` only.
 *
 * x-model IS NOT USABLE AT ALL, which is the half of this that reading the directives does not
 * show. The CSP build implements x-model by evaluating `<expression> = __placeholder` - an
 * assignment, which its evaluator cannot resolve - so every x-model bound control was inert
 * under CSP while looking entirely normal. Hyva's CSP theme uses x-model in ZERO of its 320
 * templates; it binds `:value` and names a setter on `@change`/`@input`. Hence the ban below.
 *
 * NONE OF THIS IS A SUBSTITUTE FOR LOADING THE PAGE. This file proves the markup carries no
 * construct the CSP build refuses; it cannot prove the component behaves. The two-store
 * browser check is still owed.
 *
 * @coversNothing
 */
#[CoversNothing]
class TheTemplatesSurviveAStrictCspStoreTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** This package ships fourteen templates. A shrunken search space reads like a clean one. */
    private const TEMPLATE_FLOOR = 14;

    /** Directives found across those templates when this floor was set: 78. */
    private const DIRECTIVE_FLOOR = 70;

    /**
     * Directives whose value is not a JavaScript expression at all.
     *
     * x-cloak and x-ref take a plain name; x-transition:* take a class list. The CSP
     * evaluator never sees any of them.
     */
    private const NOT_EXPRESSIONS = [
        'x-cloak',
        'x-ref',
        'x-transition',
        'x-transition:enter',
        'x-transition:enter-start',
        'x-transition:enter-end',
        'x-transition:leave',
        'x-transition:leave-start',
        'x-transition:leave-end',
    ];

    /**
     * WHAT THE CSP EVALUATOR CAN RESOLVE: a dotted path of identifiers, and nothing else.
     *
     * This mirrors `expression.split(".")` plus the scope walk rather than enumerating
     * forbidden characters, so a construct nobody thought of is refused by default instead of
     * slipping through a gap in a blocklist.
     */
    private const RESOLVABLE_PATH = '/^[A-Za-z_$][A-Za-z0-9_$]*(?:\.[A-Za-z_$][A-Za-z0-9_$]*)*$/';

    /** An Alpine directive and its value, in emitted markup. */
    private const DIRECTIVE = '/(?<![\w\-])((?:x\-[a-z][a-z0-9:.\-]*)|(?:@[a-z][a-z0-9.\-]*)'
        . '|(?::[a-z][a-z0-9\-]*))\s*=\s*"([^"]*)"/i';

    // ───────────────────────────────────────────────────────── the search space

    /**
     * Every shipped template: path relative to the templates directory => raw source.
     *
     * @return array<string, string>
     */
    private static function templates(): array
    {
        $dir = self::ROOT . '/view/frontend/templates';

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

        if (count($found) < self::TEMPLATE_FLOOR) {
            throw new RuntimeException(sprintf(
                'found %d templates where this package ships %d. THROWN rather than asserted: '
                . 'every case below is driven by what this returns, and an empty list satisfies '
                . 'all of them',
                count($found),
                self::TEMPLATE_FLOOR
            ));
        }

        return $found;
    }

    /**
     * The markup a browser receives: PHP blocks and <script> bodies removed.
     *
     * BOTH REMOVALS MATTER. A template's own docblock discusses the directives it used to
     * carry, and a sweep that reads a file's prose as its subject accuses it of what it says
     * it fixed. A <script> body is real JavaScript, where a call and a ternary are correct.
     */
    private static function markup(string $source): string
    {
        $markup = (string) preg_replace('/<script\b[\s\S]*?<\/script>/i', '', $source);

        return (string) preg_replace('/<\?(?:php|=)[\s\S]*?\?>/', '', $markup);
    }

    /**
     * Every directive in one template's markup that the CSP build could not evaluate.
     *
     * @return list<string> human-readable findings, empty when the markup is clean
     */
    private static function unevaluableDirectives(string $source): array
    {
        $findings = [];

        preg_match_all(self::DIRECTIVE, self::markup($source), $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $name  = $match[1];
            $value = trim($match[2]);

            if (in_array($name, self::NOT_EXPRESSIONS, true)) {
                continue;
            }

            // x-model is unevaluable WHATEVER its value: the build evaluates
            // `<value> = __placeholder`, an assignment, to write back.
            if ($name === 'x-model' || str_starts_with($name, 'x-model.')) {
                $findings[] = $name . '="' . $value . '" (x-model evaluates an assignment)';
                continue;
            }

            // x-for hands the evaluator only the text after ` in `.
            if ($name === 'x-for') {
                $parts = preg_split('/\s+(?:in|of)\s+/', $value, 2);
                $value = is_array($parts) && isset($parts[1]) ? trim($parts[1]) : $value;
            }

            if (preg_match(self::RESOLVABLE_PATH, $value) !== 1) {
                $findings[] = $name . '="' . $value . '"';
            }
        }

        return $findings;
    }

    private static function countDirectives(string $source): int
    {
        return (int) preg_match_all(self::DIRECTIVE, self::markup($source));
    }

    // ───────────────────────────────────────────────────── the rule: directives

    public function testNoDirectiveUsesAConstructTheCspBuildCannotEvaluate(): void
    {
        $templates = self::templates();
        $examined  = 0;
        $offenders = [];

        foreach ($templates as $relative => $source) {
            $examined += self::countDirectives($source);
            foreach (self::unevaluableDirectives($source) as $finding) {
                $offenders[] = $relative . ': ' . $finding;
            }
        }

        // THE DENOMINATOR. "No offenders" over nothing examined is not a result.
        self::assertGreaterThanOrEqual(
            self::DIRECTIVE_FLOOR,
            $examined,
            sprintf(
                'only %d Alpine directives were examined across %d templates, where there were '
                . '78 when this floor was set. Retarget the extraction before trusting a pass',
                $examined,
                count($templates)
            )
        );

        self::assertSame(
            [],
            $offenders,
            sprintf(
                "these directives resolve to undefined under the Alpine CSP build that Hyva "
                . "loads when script-src forbids eval, so the control silently does nothing:\n  %s\n"
                . 'Register the component with Alpine.data() and replace each expression with a '
                . 'named getter or method.',
                implode("\n  ", $offenders)
            )
        );
    }

    /**
     * Every dotted directive path whose first step is a property the template's components
     * initialise as an EMPTY object literal (`errors: {}`).
     *
     * The CSP build walks a path one step at a time and warns "unable to interpret" the moment a
     * step is undefined. `errors.nickname` over `errors: {}` is therefore undefined, and warns, on
     * every render until validation happens to fill that key - so the error message never shows
     * and the console fills. The path itself is legal; what it walks into is not. Found in the
     * browser on a strict-CSP store (2026-12-10), which the construct sweep above cannot see.
     *
     * @return list<string>
     */
    private static function pathsIntoEmptyObjects(string $source): array
    {
        preg_match_all('/<script\b[\s\S]*?<\/script>/i', $source, $scripts);
        preg_match_all('/\b([A-Za-z_$][A-Za-z0-9_$]*)\s*:\s*\{\s*\}/', implode("\n", $scripts[0]), $empty);
        $emptyProps = array_unique($empty[1]);
        if ($emptyProps === []) {
            return [];
        }

        $findings = [];
        preg_match_all(self::DIRECTIVE, self::markup($source), $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $value = trim($match[2]);
            if (preg_match(self::RESOLVABLE_PATH, $value) === 1 && str_contains($value, '.')
                && in_array(explode('.', $value)[0], $emptyProps, true)
            ) {
                $findings[] = $match[1] . '="' . $value . '"';
            }
        }

        return $findings;
    }

    public function testNoDirectivePathStepsIntoAnObjectThatStartsEmpty(): void
    {
        $offenders = [];
        foreach (self::templates() as $relative => $source) {
            foreach (self::pathsIntoEmptyObjects($source) as $finding) {
                $offenders[] = $relative . ': ' . $finding;
            }
        }

        self::assertSame(
            [],
            $offenders,
            "these directive paths step into an object the component starts as {}, so the CSP build "
            . "finds undefined and warns instead of rendering:\n  " . implode("\n  ", $offenders)
            . "\nDeclare every key the markup reads, with an empty value."
        );
    }

    public function testTheEmptyObjectPredicateCatchesThePatternAndPassesTheFix(): void
    {
        $markupPart = '<p x-show="errors.nickname" x-text="errors.nickname"></p><p x-text="label"></p>';
        $broken = "<script>\nfunction c() { return { errors: {}, label: 'x' }; }\n</script>\n" . $markupPart;
        $fixed  = "<script>\nfunction c() { return { errors: { nickname: '' }, label: 'x' }; }\n</script>\n"
            . $markupPart;

        self::assertSame(
            ['x-show="errors.nickname"', 'x-text="errors.nickname"'],
            self::pathsIntoEmptyObjects($broken),
            'CONTROL: a path into an object that starts as {} was not caught'
        );
        self::assertSame([], self::pathsIntoEmptyObjects($fixed), 'CONTROL: the fix (every key declared) was refused');
    }

    public function testEveryXDataNamesAComponentRegisteredInTheSameTemplate(): void
    {
        $examined = 0;
        $problems = [];

        foreach (self::templates() as $relative => $source) {
            preg_match_all('/\bx-data\s*=\s*"([^"]*)"/', self::markup($source), $matches);

            foreach ($matches[1] as $value) {
                $examined++;
                $name = trim($value);

                if (preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name) !== 1) {
                    $problems[] = $relative . ': x-data="' . $name . '" is not a bare identifier';
                    continue;
                }

                if (!str_contains($source, "Alpine.data('" . $name . "'")) {
                    $problems[] = $relative . ': x-data="' . $name . '" is registered nowhere in '
                        . 'this template, so the name resolves to undefined';
                }
            }
        }

        /* FIVE of the fourteen templates carry a component. It was six: recipe/list.phtml's
           toolbar became a plain GET form, so it has no Alpine at all. A DELIBERATE REMOVAL
           is the only thing that may move this number down; drift must still fail. */
        self::assertGreaterThanOrEqual(
            5,
            $examined,
            'only ' . $examined . ' x-data attributes were found, where five templates carry one'
        );
        self::assertSame([], $problems);
    }

    // ──────────────────────────────────────────────── the rule: Alpine magics

    /**
     * EVERY MAGIC ALPINE ACTUALLY REGISTERS, in both builds this theme ships.
     *
     * Measured, not remembered: `grep -o 'magic("[a-zA-Z]*"' alpine3.js alpine3-csp.js` gives
     * the same nine in each. There is no `$cleanup` - `cleanup` is the third argument of a
     * DIRECTIVE callback, not a component magic - and the affiliate drawer called
     * `this.$cleanup(...)` in its init(), so init() threw TypeError every time the drawer
     * rendered, on a plain store as much as a CSP one. Nothing anywhere noticed, because the
     * listener it had already registered on the line before still worked.
     */
    private const ALPINE_MAGICS = [
        'data',
        'dispatch',
        'el',
        'id',
        'nextTick',
        'refs',
        'root',
        'store',
        'watch',
        // $event exists only inside an x-on expression, where Alpine injects it into scope.
        'event',
    ];

    /**
     * Alpine magics a template reaches for, by name.
     *
     * @return list<string> findings, empty when every magic used really exists
     */
    private static function unknownMagics(string $source): array
    {
        $unknown = [];

        /* `this.$x` in a component body, and `$x` in a directive value. PHP variables cannot
           appear in either position: a directive value is judged on stripped markup, and PHP
           has no `this.`.

           THE JAVASCRIPT COMMENTS COME OUT FIRST, and that is not fastidiousness: the first
           run of this case reported the drawer's own note explaining the $cleanup bug as an
           occurrence of the bug. A sweep that reads a file's prose as its subject accuses it
           of what it says it fixed - the same flaw caught earlier in a `<form` count. */
        preg_match_all('/\bthis\.\$([A-Za-z][A-Za-z0-9]*)/', self::codeOnly($source), $fromBodies);

        preg_match_all(self::DIRECTIVE, self::markup($source), $directives, PREG_SET_ORDER);
        $fromDirectives = [];
        foreach ($directives as $directive) {
            preg_match_all('/(?<![\w.$])\$([A-Za-z][A-Za-z0-9]*)/', $directive[2], $found);
            foreach ($found[1] as $magic) {
                $fromDirectives[] = $magic;
            }
        }

        foreach ([$fromBodies[1], $fromDirectives] as $set) {
            foreach ($set as $magic) {
                if (!in_array($magic, self::ALPINE_MAGICS, true)) {
                    $unknown[] = '$' . $magic;
                }
            }
        }

        return array_values(array_unique($unknown));
    }

    /**
     * A template with its comments removed - PHP's and JavaScript's.
     *
     * The `//` strip skips `://`, so a literal URL in a script body is not truncated. Over-
     * stripping could only REMOVE text here, and removed text is a magic this sweep would
     * then fail to see.
     */
    private static function codeOnly(string $source): string
    {
        $code = (string) preg_replace('/<\?php\s*\/\*[\s\S]*?\*\/\s*\?>/', '', $source);
        $code = (string) preg_replace('/\/\*[\s\S]*?\*\//', '', $code);

        return (string) preg_replace('/(?<!:)\/\/[^\r\n]*/', '', $code);
    }

    public function testNoTemplateReachesForAnAlpineMagicThatDoesNotExist(): void
    {
        $examined = 0;
        $unknown  = [];

        foreach (self::templates() as $relative => $source) {
            $examined += (int) preg_match_all(
                '/\bthis\.\$([A-Za-z][A-Za-z0-9]*)/',
                self::codeOnly($source)
            );

            foreach (self::unknownMagics($source) as $magic) {
                $unknown[] = $relative . ': ' . $magic;
            }
        }

        // THE DENOMINATOR. Four `this.$magic` uses when this floor was set.
        self::assertGreaterThanOrEqual(
            3,
            $examined,
            'only ' . $examined . ' Alpine magic uses were found, where there are 4 - a sweep '
            . 'that reads none of them reports a clean result about nothing'
        );

        self::assertSame(
            [],
            $unknown,
            'these are not magics Alpine registers, so the call throws TypeError wherever it '
            . "runs - on a plain store as much as a CSP one:\n  " . implode("\n  ", $unknown)
        );
    }

    /** CONTROL. The magic sweep asserts an absence, so it needs a specimen. */
    public function testTheMagicSweepCatchesTheOneThatWasThere(): void
    {
        $planted = "<script>\nfunction c() { return { init() { this.\$cleanup(() => {}); } }; }\n</script>";

        self::assertSame(
            ['$cleanup'],
            self::unknownMagics($planted),
            'positive control: $cleanup is not an Alpine magic and must be reported'
        );

        $innocent = "<script>\nfunction c() { return { init() { this.\$nextTick(() => {}); "
            . "this.\$refs.x.focus(); this.\$dispatch('e'); } }; }\n</script>";

        self::assertSame(
            [],
            self::unknownMagics($innocent),
            'negative control: $nextTick, $refs and $dispatch are real and must be left alone'
        );
    }

    // ───────────────────────────────────────────────── the rule: inline scripts

    /**
     * Templates with an inline script, and the script/registration counts in each.
     *
     * `type="application/ld+json"` is DATA, not script: it is not a script-src subject and it
     * must not be registered. recipe/schema.phtml is the one such block, and the fact that it
     * is correctly left alone is what proves this discriminator is doing something.
     *
     * @return array<string, array{int, int}> template => [executable scripts, registrations]
     */
    private static function inlineScriptCounts(): array
    {
        $counts = [];

        foreach (self::templates() as $relative => $source) {
            preg_match_all('/<script\b([^>]*)>/i', $source, $opens);

            $executable = 0;
            foreach ($opens[1] as $attributes) {
                if (!preg_match('/type\s*=\s*"application\/(?:ld\+json|json)"/i', $attributes)) {
                    $executable++;
                }
            }

            $registrations = (int) preg_match_all('/\$hyvaCsp->registerInlineScript\(\)/', $source);

            if ($executable > 0 || $registrations > 0 || $opens[0] !== []) {
                $counts[$relative] = [$executable, $registrations];
            }
        }

        return $counts;
    }

    public function testEveryExecutableInlineScriptIsRegisteredWithTheCspHelper(): void
    {
        $counts = self::inlineScriptCounts();

        // FLOOR AND DENOMINATOR: six templates carry a <script>, five of them executable.
        self::assertGreaterThanOrEqual(
            6,
            count($counts),
            'only ' . count($counts) . ' templates with a <script> were found, where six carry one'
        );

        $executableTotal = array_sum(array_map(static fn (array $c): int => $c[0], $counts));
        self::assertGreaterThanOrEqual(
            5,
            $executableTotal,
            'only ' . $executableTotal . ' executable inline scripts were found, where there are five'
        );

        $problems = [];
        foreach ($counts as $relative => [$executable, $registrations]) {
            if ($executable > 0 && $registrations < $executable) {
                $problems[] = sprintf(
                    '%s has %d executable inline script(s) and %d registration(s)',
                    $relative,
                    $executable,
                    $registrations
                );
            }

            if ($executable > 0 && !str_contains((string) self::templates()[$relative], 'HyvaCsp')) {
                $problems[] = $relative . ' never requires HyvaCsp, so $hyvaCsp is undefined there';
            }
        }

        self::assertSame(
            [],
            $problems,
            "an unregistered inline <script> is refused outright on a store with script-src "
            . "enforced, and the component factory then does not exist:\n  "
            . implode("\n  ", $problems)
        );
    }

    /**
     * THE DISCRIMINATOR, STATED. The ld+json block must NOT be registered - if this ever
     * reports it as needing registration, the predicate above has started demanding something
     * of data as well as of code, and "every script is registered" would then be a claim about
     * a rule nobody meant.
     */
    public function testTheLinkedDataBlockIsNotTreatedAsScript(): void
    {
        $schema = self::templates()['recipe/schema.phtml'];

        self::assertStringContainsString('type="application/ld+json"', $schema);
        self::assertStringNotContainsString(
            'registerInlineScript',
            $schema,
            'an application/ld+json block is not a script-src subject and must not be registered'
        );
        self::assertSame(
            [0, 0],
            self::inlineScriptCounts()['recipe/schema.phtml'],
            'the ld+json block was counted as an executable script'
        );
    }

    // ──────────────────────────────────────────────── the rule: specific cures

    /**
     * The review form must be real markup inside a real form.
     *
     * The whole "Write a Review" UI used to sit inside `<template x-if>`, which renders
     * nothing until Alpine clones it, and there was no <form> element in the file at all.
     */
    public function testTheReviewFormIsRealMarkupInsideARealPostForm(): void
    {
        $source = self::templates()['recipe/reviews.phtml'];
        $markup = self::markup($source);

        self::assertMatchesRegularExpression(
            '/<form\b[\s\S]{0,400}?method="post"/',
            $markup,
            'recipe/reviews.phtml has no <form method="post">, so with Alpine blocked there is '
            . 'nothing to submit - and the Luma twin is a real posting form'
        );
        self::assertStringContainsString(
            "getBlockHtml('formkey')",
            $source,
            'the form carries no form key, so Magento refuses the POST'
        );

        $inside = self::controlsInsideATemplateElement($markup, ['nickname', 'review_text']);

        self::assertSame(
            [],
            $inside,
            'these controls are inside a <template>, which renders nothing until Alpine clones '
            . 'it - so on a store where Alpine does not run the form is not broken, it is '
            . 'absent: ' . implode(', ', $inside)
        );
    }

    /**
     * Which of the named controls fall inside a <template> element.
     *
     * @param list<string> $controlNames
     * @return list<string>
     */
    private static function controlsInsideATemplateElement(string $markup, array $controlNames): array
    {
        preg_match_all('/<template\b[\s\S]*?<\/template>/i', $markup, $regions);

        $inside = [];
        foreach ($controlNames as $control) {
            foreach ($regions[0] as $region) {
                if (str_contains($region, 'name="' . $control . '"')) {
                    $inside[] = $control;
                    break;
                }
            }
        }

        return $inside;
    }

    /**
     * F-C4. The hidden JSON fields have to be right before Alpine runs, because when Alpine
     * never runs the form posts anyway and the controller saves a recipe with no ingredients
     * and no steps, reporting success.
     *
     * @param string $field
     * @dataProvider hiddenJsonFields
     */
    #[DataProvider('hiddenJsonFields')]
    public function testEachHiddenJsonFieldCarriesAnEmptyArrayDefault(string $field): void
    {
        $markup = self::markup(self::templates()['recipe/submit.phtml']);

        self::assertMatchesRegularExpression(
            '/<input[^>]*\bname="' . preg_quote($field, '/') . '"[^>]*\bvalue="\[\]"/',
            $markup,
            $field . ' has no literal value="[]", so with Alpine blocked it submits the empty '
            . 'string and the controller stores a recipe with none of them'
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hiddenJsonFields(): array
    {
        return [
            'ingredients_json' => ['ingredients_json'],
            'steps_json'       => ['steps_json'],
        ];
    }

    /**
     * F-C5. The listing toolbar must state the page's own filter state server-side.
     */
    public function testTheListingToolbarIsAServerRenderedGetForm(): void
    {
        $source = self::templates()['recipe/list.phtml'];
        $markup = self::markup($source);

        self::assertSame(1, preg_match_all('/<form\b/', $markup), 'the toolbar is not one form');
        self::assertStringContainsString('method="get"', $markup);
        self::assertStringContainsString(
            'type="submit"',
            $markup,
            'without a submit control the form does not navigate, on Enter or otherwise'
        );
        self::assertStringContainsString(
            'selected="selected"',
            $source,
            'no <option> is marked selected server-side, so a filtered URL renders the right '
            . 'grid with every dropdown reading "All"'
        );
        self::assertMatchesRegularExpression(
            '/name="q"[\s\S]{0,400}?value="/',
            $markup,
            'the search box does not carry the keyword as a value'
        );
        self::assertMatchesRegularExpression(
            '/<a\b[\s\S]{0,400}?Clear/',
            $source,
            'Clear is not an anchor, so it does not exist until Alpine runs'
        );
        self::assertStringNotContainsString(
            'x-cloak',
            $markup,
            'a control hidden behind x-cloak does not exist on a page where Alpine never runs'
        );
    }

    /**
     * F-C6. WCAG 2.2 3.2.2 On Input, Level A. Changing a filter or typing a character used to
     * navigate the whole page after a debounce, reloading mid-word and throwing focus to the
     * top of the document.
     */
    public function testNothingNavigatesOnChangingAFilterOrTypingInTheSearchBox(): void
    {
        $listing  = self::templates()['recipe/list.phtml'];
        $markup   = self::markup($listing);
        $examined = 0;
        $problems = [];

        foreach (['@input', '@change', '@keyup', '@keydown'] as $directive) {
            $examined++;
            if (preg_match('/' . preg_quote($directive, '/') . '[.a-z]*\s*=/i', $markup)) {
                $problems[] = $directive . ' is still bound in the listing toolbar';
            }
        }

        self::assertSame(4, $examined, 'the four input-event directives a toolbar could use');

        foreach (['window.location', 'location.href', 'location.assign', 'location.replace'] as $nav) {
            if (str_contains($listing, $nav)) {
                $problems[] = $nav . ' is still reachable from the listing';
            }
        }

        self::assertSame(
            [],
            $problems,
            'the listing navigates from an input event again: ' . implode(', ', $problems)
        );
    }

    // ───────────────────────────────────────────────────────────────── controls

    /**
     * THE PREDICATE MUST REFUSE EVERY CONSTRUCT IT CLAIMS TO.
     *
     * Each of these is a real directive value that was in this package before the cure, or a
     * near neighbour of one. A predicate with a hole in it reports a clean sweep over exactly
     * the markup it cannot read.
     *
     * @param string $directive
     * @param string $value
     * @dataProvider refusedConstructs
     */
    #[DataProvider('refusedConstructs')]
    public function testThePredicateRefusesEveryConstructTheCspBuildCannot(
        string $directive,
        string $value
    ): void {
        $markup = sprintf('<div %s="%s"></div>', $directive, $value);

        self::assertNotSame(
            [],
            self::unevaluableDirectives($markup),
            sprintf('positive control: %s="%s" must be refused', $directive, $value)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedConstructs(): array
    {
        return [
            'a factory call in x-data'   => ['x-data', 'blueRecipeReview()'],
            'an inline object literal'   => ['x-data', '{ open: false, close() {} }'],
            'a negation'                 => ['x-if', '!submitted'],
            'a ternary'                  => [':class', "errors.nickname ? 'border-red-400' : ''"],
            'two negations and an and'   => ['x-show', '!loading && !success'],
            'an or'                      => ['x-show', 'loading || success'],
            'arithmetic'                 => ['x-text', 'index + 1'],
            'a bracket index'            => ['x-model', "filters['cuisine']"],
            'a strict comparison'        => [':aria-checked', 'rating === 3'],
            'an assignment'              => ['@click', 'rating = 3'],
            'a method call'              => ['@click', 'close()'],
            'a call with an argument'    => ['@click', "copyToClipboard('https://x.invalid/')"],
            'a getter call in a bind'    => [':value', 'ingredientsJson()'],
            'a template literal'         => ['x-text', '`${count} found`'],
            'x-model even when bare'     => ['x-model', 'nickname'],
            'an x-for over a call'       => ['x-for', '(row, index) in rows()'],
            'an undefined-looking blank' => ['x-show', ''],
        ];
    }

    /**
     * AND IT MUST ACCEPT WHAT THE BUILD REALLY DOES RESOLVE. A predicate that refused
     * everything would pass the control above and make the sweep useless - and worse, it
     * would push correct markup into a needless rewrite.
     *
     * @param string $directive
     * @param string $value
     * @dataProvider acceptedConstructs
     */
    #[DataProvider('acceptedConstructs')]
    public function testThePredicateAcceptsWhatTheCspBuildResolves(
        string $directive,
        string $value
    ): void {
        $markup = sprintf('<div %s="%s"></div>', $directive, $value);

        self::assertSame(
            [],
            self::unevaluableDirectives($markup),
            sprintf('negative control: %s="%s" is resolvable and must be left alone', $directive, $value)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedConstructs(): array
    {
        return [
            'a registered component name' => ['x-data', 'blueRecipeReview'],
            'a bare property'             => ['x-show', 'loading'],
            'a dotted path'               => ['x-text', 'errors.nickname'],
            'a method name on an event'   => ['@click', 'close'],
            'a modified event'            => ['@keydown.escape.window', 'close'],
            'a submit with a modifier'    => ['@submit.prevent', 'submitReview'],
            'a bound getter'              => [':class', 'nicknameClass'],
            'a bound boolean'             => [':disabled', 'loading'],
            // The one x-for form, proven against Hyva's own CSP theme, which uses it nine
            // times: x-for parses the alias list itself and evaluates only `ingredients`.
            'an x-for over a property'    => ['x-for', '(ingredient, index) in ingredients'],
            'an x-for over a path'        => ['x-for', '(rate, index) in carrier.rates'],
            'a transition class list'     => ['x-transition:enter', 'ease-out duration-200'],
            'a ref name'                  => ['x-ref', 'closeBtn'],
        ];
    }

    /**
     * A SPECIMEN PLANTED IN A TEMPLATE THAT IS REALLY CLEAN, run through the real file-level
     * sweep rather than the regex alone.
     *
     * This is the one control that exercises the whole path: PHP stripping, script stripping,
     * extraction and judgement. The unmodified template is asserted clean first, so the red is
     * attributable to the specimen and to nothing else.
     *
     * @param string $template
     * @dataProvider currentlyCleanTemplates
     */
    #[DataProvider('currentlyCleanTemplates')]
    public function testAPlantedSpecimenInACleanTemplateIsCaught(string $template): void
    {
        $templates = self::templates();
        self::assertArrayHasKey($template, $templates, $template . ' is not in this package');

        $clean = $templates[$template];
        self::assertSame(
            [],
            self::unevaluableDirectives($clean),
            $template . ' is not clean, so it cannot serve as the baseline for a planted specimen'
        );

        $planted = $clean . "\n<div x-show=\"!ready\" @click=\"dismiss()\"></div>\n";
        $found   = self::unevaluableDirectives($planted);

        self::assertCount(
            2,
            $found,
            'the sweep found ' . count($found) . ' of the 2 specimens planted in ' . $template
            . ': ' . implode(', ', $found)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function currentlyCleanTemplates(): array
    {
        return [
            'recipe/steps.phtml'          => ['recipe/steps.phtml'],
            'recipe/nutrition.phtml'      => ['recipe/nutrition.phtml'],
            'writer/profile.phtml'        => ['writer/profile.phtml'],
            'product/recipes-tab.phtml'   => ['product/recipes-tab.phtml'],
        ];
    }

    /**
     * AND THE INLINE-SCRIPT PREDICATE NEEDS ITS OWN SPECIMEN, for the same reason: it asserts
     * an absence of unregistered scripts.
     */
    public function testTheInlineScriptPredicateCatchesAnUnregisteredBlock(): void
    {
        $unregistered = "<script>\nfunction x() { return {}; }\n</script>\n<div x-data=\"x\"></div>";

        preg_match_all('/<script\b([^>]*)>/i', $unregistered, $opens);
        self::assertCount(1, $opens[0], 'the specimen must present exactly one script block');
        self::assertDoesNotMatchRegularExpression(
            '/type\s*=\s*"application\/(?:ld\+json|json)"/i',
            $opens[1][0],
            'the specimen must look executable'
        );
        self::assertSame(
            0,
            preg_match_all('/\$hyvaCsp->registerInlineScript\(\)/', $unregistered),
            'the specimen must carry no registration'
        );

        // And the ld+json shape must be excluded by the same reading.
        $data = '<script type="application/ld+json">{"@type":"Recipe"}</script>';
        preg_match_all('/<script\b([^>]*)>/i', $data, $dataOpens);
        self::assertMatchesRegularExpression(
            '/type\s*=\s*"application\/(?:ld\+json|json)"/i',
            $dataOpens[1][0],
            'the discriminator no longer recognises linked data'
        );
    }
}
