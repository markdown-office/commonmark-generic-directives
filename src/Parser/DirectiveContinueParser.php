<?php

declare(strict_types=1);

namespace MarkdownOffice\CommonMark\Directive\Parser;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;
use MarkdownOffice\CommonMark\Directive\Directive\DirectiveSyntax;
use MarkdownOffice\CommonMark\Directive\DirectiveType;
use MarkdownOffice\CommonMark\Directive\Node\DirectiveBlock;

/**
 * Carries one directive block from the line that opened it to the line that closes it.
 *
 * The closing rule is the only interesting part. A container opened with N colons closes
 * on a line of M colons where M >= N — so `:::col` cannot be closed by a stray `::` in
 * its body, and a container opened with four colons stays open over a line of three.
 *
 * A leaf has no body and does not look for a fence. It ends where its line ends, and it
 * ends by returning `null` rather than by reporting itself finished: a block that reports
 * itself finished takes the rest of the line down with it, so a leaf written on the line
 * before a paragraph would swallow that paragraph.
 */
final class DirectiveContinueParser extends AbstractBlockContinueParser
{
    /** @var DirectiveBlock */
    private AbstractBlock $block;

    public function __construct(DirectiveBlock $block, private readonly int $colons = 3)
    {
        $this->block = $block;
    }

    public function getBlock(): AbstractBlock
    {
        return $this->block;
    }

    public function isContainer(): bool
    {
        return $this->block->getType() === DirectiveType::Container;
    }

    public function canHaveLazyContinuationLines(): bool
    {
        return false;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): ?BlockContinue
    {
        if (!$this->isContainer()) {
            return BlockContinue::none();
        }

        if ($this->isClosingFence($cursor, $activeBlockParser)) {
            return BlockContinue::finished();
        }

        // The cursor stays where the line starts. The body is the author's Markdown as
        // written, so its indentation is left for the blocks inside to read: a code line, an
        // indented code block and a list item's continuation all depend on it.
        return BlockContinue::at($cursor);
    }

    /**
     * Whether the line closes this container, read without moving the cursor.
     *
     * Four spaces of indent make a line code rather than a fence, the same rule that keeps
     * `    :::a` from opening a container.
     */
    private function isClosingFence(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): bool
    {
        if ($cursor->isIndented() || $this->block->hasOpenNestedContainer()) {
            return false;
        }

        $line = \ltrim($cursor->getRemainder(), " \t");

        return \preg_match(DirectiveSyntax::closingPattern($this->colons), $line) === 1
            && !self::isTakenByRawBlock($cursor, $activeBlockParser);
    }

    /**
     * Whether the line belongs to a fenced code block or an HTML block open in the body.
     *
     * A container is asked about a line before the blocks inside it are, so without this a
     * `:::` written in a code fence or an HTML comment would close the container from
     * inside them. The innermost open block is asked, on a copy of the cursor, whether it
     * takes the line: a fence takes every line up to its own closing fence, and an HTML
     * comment that ended on an earlier line takes none.
     */
    private static function isTakenByRawBlock(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): bool
    {
        $block = $activeBlockParser->getBlock();

        if (!$block instanceof FencedCode && !$block instanceof HtmlBlock) {
            return false;
        }

        return $activeBlockParser->tryContinue(clone $cursor, $activeBlockParser) !== null;
    }

    public function closeBlock(): void
    {
        if (!$this->isContainer()) {
            return;
        }

        // Tell the container we were nested in that it has one fewer child to wait for,
        // so its own closing fence is honoured again on the next line. The one we were
        // nested in is the nearest ancestor that is a container, which is the one the
        // start parser counted this container against.
        $parent = DirectiveBlock::enclosing($this->block->parent());

        if ($parent !== null) {
            $parent->closeNestedContainer();
        }
    }
}
