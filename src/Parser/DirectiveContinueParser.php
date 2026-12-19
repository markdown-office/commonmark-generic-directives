<?php

declare(strict_types=1);

namespace MarkdownOffice\CommonMark\Directive\Parser;

use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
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
     * CommonMark asks the directive before its children. Each continuing list item
     * consumes its content indent before the four-column code rule applies.
     */
    private function isClosingFence(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): bool
    {
        if ($this->block->hasOpenNestedContainer()) {
            return false;
        }

        $line = \ltrim($cursor->getRemainder(), " \t");

        if (\preg_match(DirectiveSyntax::closingPattern($this->colons), $line) !== 1) {
            return false;
        }

        $block = $activeBlockParser->getBlock();
        $indent = $cursor->getIndent();

        foreach ($this->innerContainers($block) as $container) {
            // A line of colons has no quote marker. The quote and its children end here.
            if ($container instanceof BlockQuote) {
                return $indent < Cursor::INDENT_LEVEL;
            }

            $data = $container->getListData();
            $width = $data->markerOffset + $data->padding;

            if ($indent < $width) {
                // The fence falls outside this item and any raw block inside it.
                return $indent < Cursor::INDENT_LEVEL;
            }

            $indent -= $width;
        }

        if ($indent >= Cursor::INDENT_LEVEL) {
            return false;
        }

        // A fenced code block or an HTML block can still claim the line. An HTML
        // comment that ended on the previous line will decline it.
        if ($block instanceof FencedCode || $block instanceof HtmlBlock) {
            return $activeBlockParser->tryContinue(clone $cursor, $activeBlockParser) === null;
        }

        return true;
    }

    /**
     * Only the containers inside this directive have yet to consume their indentation.
     *
     * @return list<ListItem|BlockQuote> From the outermost container to the active block.
     */
    private function innerContainers(AbstractBlock $block): array
    {
        $containers = [];

        for ($node = $block; $node !== null && $node !== $this->block; $node = $node->parent()) {
            if ($node instanceof ListItem || $node instanceof BlockQuote) {
                $containers[] = $node;
            }
        }

        return \array_reverse($containers);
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
