<?php

declare(strict_types=1);

use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use MarkdownOffice\CommonMark\Directive\Node\DirectiveInline;
use MarkdownOffice\CommonMark\Directive\Node\DirectiveBlock;

/**
 * The cases that only showed up once the thing ran against real Markdown.
 *
 * Each of these was a bug at some point. They are here rather than folded into the
 * general tests because the reason each one matters is not obvious from the assertion.
 */
describe('a leaf never eats the line after it', function () {
    it('leaves the next paragraph alone', function () {
        expect(trim(render("::image\nafter")))
            ->toBe('<div data-directive="image"></div>' . "\n" . '<p>after</p>');
    });

    it('leaves a heading alone', function () {
        expect(trim(render("::image\n# H")))
            ->toBe('<div data-directive="image"></div>' . "\n" . '<h1>H</h1>');
    });

    it('leaves another leaf alone', function () {
        expect(trim(render("::a\n::b")))
            ->toBe('<div data-directive="a"></div>' . "\n" . '<div data-directive="b"></div>');
    });

    it('behaves the same whether or not a blank line separates them', function () {
        expect(trim(render("::a\n\nafter")))->toBe(trim(render("::a\nafter")));
    });
});

describe('a container does eat the lines it should', function () {
    it('takes everything up to its fence, blank lines included', function () {
        expect(trim(render(":::a\none\n\ntwo\n:::")))
            ->toBe('<div data-directive="a"><p>one</p>' . "\n" . '<p>two</p></div>');
    });

    it('still stops at its fence rather than running to the end', function () {
        expect(trim(render(":::a\nin\n:::\nout")))->toEndWith('<p>out</p>');
    });

    it('takes a nested leaf', function () {
        expect(render(":::a\n::b{x=1}\n:::"))->toContain('<div data-directive="b" x="1">');
    });

    it('takes a fenced code block verbatim', function () {
        expect(render(":::a\n```\n:::not\n```\n:::"))
            ->toContain('<pre><code>:::not');
    });
});

describe('a container keeps the indentation of its body', function () {
    // The body is the author's Markdown as written. A container that steps past the spaces
    // at the start of each line takes them from the blocks inside, and every block that
    // reads indentation then reads something else.
    it('keeps the indentation of a line of code', function () {
        expect(render(":::a\n```\nif x:\n    y\n```\n:::"))
            ->toContain("<pre><code>if x:\n    y\n</code></pre>");
    });

    it('reads four spaces of indent as an indented code block', function () {
        expect(trim(render(":::a\n    code\n:::")))
            ->toBe('<div data-directive="a"><pre><code>code' . "\n" . '</code></pre></div>');
    });

    it('keeps the continuation of a list item in the item', function () {
        expect(render(":::a\n- one\n\n  two\n:::"))
            ->toContain("<li>\n<p>one</p>\n<p>two</p>\n</li>");
    });

    it('keeps the inner list under its parent item', function () {
        expect(render(":::note\n- a\n  - b\n:::"))
            ->toContain("<li>a\n<ul>\n<li>b</li>\n</ul>\n</li>");
    });

    it('reads an indented fence as code rather than as its closing fence', function () {
        expect(trim(render(":::a\n    :::\n:::")))
            ->toBe('<div data-directive="a"><pre><code>:::' . "\n" . '</code></pre></div>');
    });

    it('still closes on a fence indented by up to three spaces', function () {
        expect(trim(render(":::a\nin\n   :::\nout")))->toEndWith('<p>out</p>');
    });

    it('measures a closing fence from the list content column', function (string $body) {
        $html = trim(render(":::note\n{$body}\nAfter"));

        expect($html)->toEndWith("</ul></div>\n<p>After</p>")
            ->and($html)->not->toContain(':::');
    })->with([
        'two columns past the bullet content' => "- a\n    :::",
        'three columns past the bullet content' => "- a\n     :::",
        'a tab advances to column four' => "- a\n\t:::",
        'an indented bullet' => "  - a\n       :::",
        'both list items continue' => "- a\n  - b\n       :::",
        'only the outer item continues' => "- a\n  100. b\n    :::",
        'the quote inside the item ends' => "- > a\n    :::",
        'the item itself is active' => "-\n    :::",
    ]);

    it('keeps four columns of extra indentation as code in a list item', function () {
        expect(trim(render(":::note\n- a\n\n      :::\n:::\nAfter")))
            ->toContain("<pre><code>:::\n</code></pre>")
            ->toEndWith("</div>\n<p>After</p>");
    });

    it('does not count the indentation of an item inside a quote that ended', function () {
        expect(trim(render(":::note\n> - a\n    :::\n:::\nAfter")))
            ->toContain("<li>a\n:::</li>")
            ->toEndWith("</blockquote></div>\n<p>After</p>");
    });

    it('does not subtract the width of an item the fence cannot reach', function () {
        expect(trim(render(":::note\n100. a\n\n    :::\n:::\nAfter")))
            ->toContain("<pre><code>:::\n</code></pre>")
            ->toEndWith("</div>\n<p>After</p>");
    });
});

describe('a fence written in a code block or an HTML block is theirs', function () {
    // A container is asked about each line before the blocks inside it are, so a `:::`
    // that is the content of a code fence or an HTML comment reached the container first
    // and closed it from inside them.
    it('leaves a fence in a code block to the code block', function () {
        expect(trim(render(":::a\n````\n:::\n````\n:::\nafter")))->toBe(
            '<div data-directive="a"><pre><code>:::' . "\n" . '</code></pre></div>' . "\n"
            . '<p>after</p>'
        );
    });

    it('leaves a fence in an HTML comment to the comment', function () {
        expect(trim(render(":::a\n<!--\n:::\n-->\n:::\nafter")))->toBe(
            '<div data-directive="a"><!--' . "\n" . ':::' . "\n" . '--></div>' . "\n"
            . '<p>after</p>'
        );
    });

    it('closes on the fence after an HTML comment that has ended', function () {
        expect(trim(render(":::a\n<!-- note -->\n:::\nafter")))->toBe(
            '<div data-directive="a"><!-- note --></div>' . "\n" . '<p>after</p>'
        );
    });

    it('closes on the fence after a code block that has ended', function () {
        expect(trim(render(":::a\n```\nx\n```\n:::\nafter")))->toEndWith('<p>after</p>');
    });
});

describe('a raw block ends with the quote or list item that contains it', function () {
    it('closes the directive when the fence is outside the raw block', function (string $body) {
        $html = trim(render(":::note\n{$body}\n\nOutside"));

        expect($html)->toEndWith("</div>\n<p>Outside</p>")
            ->and($html)->not->toContain(':::');
    })->with([
        'HTML in a quote' => "> <div>Hello</div>\n:::",
        'HTML in a list item' => "- <div>Hello</div>\n:::",
        'code in a quote' => "> ~~~\n> x\n:::",
        'code in a list item' => "- ~~~\n  x\n:::",
        'one column short of an ordered item' => "1. ~~~\n   x\n  :::",
        'an indented list marker' => " - ~~~\n   x\n  :::",
        'only the outer item continues' => "- outer\n  - ~~~\n    x\n  :::",
    ]);

    it('keeps a literal fence when the list item continues', function (string $item, string $indent) {
        expect(trim(render(":::note\n{$item}~~~\n{$indent}:::\n{$indent}~~~\n:::\nOutside")))
            ->toContain("<pre><code>:::\n</code></pre>")
            ->toEndWith("</div>\n<p>Outside</p>");
    })->with([
        'bullet' => ['- ', '  '],
        'number' => ['1. ', '   '],
    ]);

    it('only checks ancestors inside the directive', function () {
        expect(trim(render("> :::note\n> ~~~\n> :::\n> ~~~\n> :::\n\nOutside")))
            ->toContain("<pre><code>:::\n</code></pre></div>")
            ->toEndWith("</blockquote>\n<p>Outside</p>");
    });
});

describe('a container leaves the document alone after it closes', function () {
    it('closes the last container without eating what follows', function () {
        $document = parse(":::a\nin\n:::\nafter");

        expect(directive($document, 'a')->children())->toHaveCount(1);
    });

    it('survives two containers in a row', function () {
        expect(trim(render(":::a\n1\n:::\n:::b\n2\n:::")))
            ->toBe('<div data-directive="a"><p>1</p></div>' . "\n" . '<div data-directive="b"><p>2</p></div>');
    });

    it('survives a container between two paragraphs', function () {
        expect(trim(render("before\n\n:::a\nin\n:::\n\nafter")))
            ->toBe('<p>before</p>' . "\n" . '<div data-directive="a"><p>in</p></div>' . "\n" . '<p>after</p>');
    });
});

describe('nesting depth', function () {
    it('keeps a deep chain of siblings in the right order', function () {
        $document = parse(":::a\n:::b\n:::c\nx\n:::\n:::\n:::");

        $names = array_map(
            static fn (DirectiveBlock|DirectiveInline $node): ?string => $node->getName(),
            directives($document)
        );

        expect($names)->toBe(['a', 'b', 'c']);
    });

    it('gives the outermost container every sibling and body', function () {
        $outer = directive(parse(":::a\n:::b\n1\n:::\n2\n:::c\n3\n:::\n4\n:::"), 'a');

        expect($outer->children())->toHaveCount(4);
    });

    it('reports no container as still open once parsing has finished', function () {
        // The counter is parse state; if it leaked it would make the second, identical
        // container in a document refuse to close.
        $outer = directive(parse(":::a\n:::b\nx\n:::\ny\n:::\n\n:::a\nz\n:::"), 'a');

        expect($outer)->toBeInstanceOf(DirectiveBlock::class);

        \assert($outer instanceof DirectiveBlock);

        expect($outer->hasOpenNestedContainer())->toBeFalse();
    });
});

describe('a container nested through another block', function () {
    // A blockquote between the two is enough: the container that waits for the nested one
    // is an ancestor rather than a parent, so anything that asks only for a parent leaves
    // the count permanently one high and the outer fence is never honoured again.
    $nested = ":::a\n> :::b\n> x\n> :::\n:::\nAFTER";

    it('closes the outer one, which is what its own fence says to do', function () use ($nested) {
        expect(trim(render($nested)))->toBe(
            '<div data-directive="a"><blockquote>' . "\n"
            . '<div data-directive="b"><p>x</p></div>' . "\n"
            . '</blockquote></div>' . "\n"
            . '<p>AFTER</p>'
        );
    });

    it('leaves no container waiting for a child once parsing has finished', function () use ($nested) {
        $outer = directive(parse($nested), 'a');

        \assert($outer instanceof DirectiveBlock);

        expect($outer->hasOpenNestedContainer())->toBeFalse()
            ->and($outer->children())->toHaveCount(1);
    });

    it('counts and un-counts the same container at any depth', function () {
        $deep = ":::a\n> > :::b\n> > x\n> > :::\n:::\nAFTER";
        $outer = directive(parse($deep), 'a');

        \assert($outer instanceof DirectiveBlock);

        expect($outer->hasOpenNestedContainer())->toBeFalse()
            ->and(trim(render($deep)))->toEndWith('<p>AFTER</p>');
    });
});

describe('the shape of what was built', function () {
    it('gives a container block children and a leaf none', function () {
        $document = parse(":::a\nbody\n:::\n\n::b");

        expect(directive($document, 'a')->children())->not->toBeEmpty()
            ->and(directive($document, 'b')->children())->toBeEmpty();
    });

    it('parses the body of a container as a block, not as literal text', function () {
        $found = directive(parse(":::a\n# Heading\n:::"), 'a');

        expect($found->lastChild())->toBeInstanceOf(Heading::class);
    });

    it('keeps a text directive inside the block it was written in', function () {
        $document = parse("# Title with :badge[OK]");

        expect(directive($document, 'badge')->parent())->toBeInstanceOf(Heading::class);
    });

    it('exposes the label both as a string and as text', function () {
        $found = directive(parse('A :badge[X] b'), 'badge');

        expect($found->getLabel())->toBe('X')
            ->and(textOf($found))->toBe('X');
    });

    it('has no text child when the label is empty', function () {
        expect(directive(parse('A :icon[]{x=1} b'), 'icon')->children())->toBeEmpty();
    });
});
