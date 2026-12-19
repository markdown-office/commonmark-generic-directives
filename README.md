# CommonMark Generic Directives

A [league/commonmark](https://commonmark.thephpleague.com/) extension implementing the
[Generic Directives RFC](https://talk.commonmark.org/t/generic-directives-plugins-syntax/444):
container (`:::`), leaf (`::`) and text (`:`) directives.

One syntax, three shapes, and nothing to register to make it parse.

```markdown
Ship it :badge[PRODUCTION]{type=success} today.

::image{src="chart.png" width=400}

:::callout{type=info title="Hosting Advantage"}
Runs on shared hosting.
:::
```

```html
<p>Ship it <span data-directive="badge" type="success">PRODUCTION</span> today.</p>
<div data-directive="image" src="chart.png" width="400"></div>
<div data-directive="callout" type="info" title="Hosting Advantage"><p>Runs on shared hosting.</p></div>
```

## Installation

```bash
composer require markdown-office/commonmark-generic-directives
```

Requires PHP 8.2 or newer and `league/commonmark` 2.10 or newer.

## Usage

```php
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\MarkdownConverter;
use MarkdownOffice\CommonMark\Directive\GenericDirectiveExtension;

$environment = new Environment();
$environment->addExtension(new CommonMarkCoreExtension());
$environment->addExtension(new GenericDirectiveExtension());

$html = (new MarkdownConverter($environment))->convert($markdown);
```

The default renderer reproduces rather than chooses: the element carries the directive's
name, and the attributes are written under the names their author gave them. What a
directive *means* is yours to decide — register your own renderer over it.

```html
<span data-directive="badge" type="success">PRODUCTION</span>
```

The container above is checked against the opening example; see
[Tests](#tests) for how.

### Writing your own renderer

```php
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use MarkdownOffice\CommonMark\Directive\Node\DirectiveBlock;

final class CalloutRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        \assert($node instanceof DirectiveBlock);

        $type = $node->getAttributes()->getString('type', 'note');

        return sprintf(
            '<aside class="callout callout--%s">%s</aside>',
            htmlspecialchars($type, ENT_QUOTES),
            $childRenderer->renderNodes($node->children())
        );
    }
}

$environment->addRenderer(DirectiveBlock::class, new CalloutRenderer(), 10);
```

## The three shapes

| Shape | Written | Contains | Name |
|---|---|---|---|
| Text | `:name[label]{attrs}` | inline Markdown | `DirectiveInline` |
| Leaf | `::name[label]{attrs}` | nothing — it is one line | `DirectiveBlock` |
| Container | `:::name{attrs}` … `:::` | any Markdown | `DirectiveBlock` |

**One colon requires brackets.** Write `:icon[]{size=2}` for an inline directive with
attributes and an empty label. Without the brackets, `:icon{size=2}` stays in the text,
just like `:D` or `:this`. Two colons introduce a leaf directive on its own line, where
the label is optional. A bare `::toc` is enough.

```markdown
Hello :D :icon[]{size=2}

::toc
```

```html
<p>Hello :D <span data-directive="icon" size="2"></span></p>
<div data-directive="toc"></div>
```

A container opens with three or more colons and closes on a line of **at least as many**.
Open with four to show a three-colon container inside it.

```markdown
:::col{width=50%}
:::note
Nested containers keep their own fences.
:::
Back in the outer one.
:::
```

```html
<div data-directive="col" width="50%"><div data-directive="note"><p>Nested containers keep their own fences.</p></div>
<p>Back in the outer one.</p></div>
```

The RFC lets the parts of a block directive be spaced out for readability — `:: name`,
`:::eval [label] {.python}`. An inline directive does not get that: `: ` is how prose
introduces a clause.

A container may be written without a name, and then it is a div carrying the attributes that
followed it.

```markdown
::: {.myClass}
some markdown
:::
```

```html
<div class="myClass"><p>some markdown</p></div>
```

The opening line may also end in colons, which mean nothing — as long as something else is on
the line, because `:::` on its own is how a container closes.

```markdown
:::::::::::: SPOILER ::::::::::::
We're going to spoil it in three
easy steps:

1. ready
2. steady
3. go
::::::::::::::::::::::::::::::::::
```

```html
<div data-directive="SPOILER"><p>We're going to spoil it in three
easy steps:</p>
<ol>
<li>ready</li>
<li>steady</li>
<li>go</li>
</ol></div>
```

## The label of a text directive

The label of a text directive is parsed as inline Markdown, so the emphasis in it is
emphasis:

```markdown
Ship it :badge[**now**]{type=success} today.
```

```html
<p>Ship it <span data-directive="badge" type="success"><strong>now</strong></span> today.</p>
```

The RFC asks for this: the content of an inline directive "may be further inline markdown
elements to be interpreted and then printed in one way or another". The string the author
wrote is kept beside the parsed form, so `getLabel()` answers with the string and the
children are the markup.

Brackets do not nest. In `:badge[see [text](url)]`, the outer `:badge` stays in the
text and CommonMark can still read the link. In `:badge[see :other]`, the label reads
“see :other” because `:other` has no brackets.

Raw HTML in a label is written as the text it is. A label is Markdown, and the package does
not let an author's text become markup in one. An autolink is Markdown and stays the link it
is.

The label of a leaf and of a container is text rather than Markdown, because neither is
content: one is the alternative text of a picture and the other a title.

## Attributes

```markdown
{width=50%}              bare value, runs to whitespace
{title="a b c"}          double-quoted, so spaces survive
{title='a "b" c'}        single-quoted, so double quotes survive
{wide}                   no value at all — present and true
{#lead .terse}           # sets id, . appends to class
```

You can also put `#id` and `.class` directly after the label, as in `:badge[]#lead.terse`,
or after the name of a block without a label, as in `:::note#lead.terse`. Several
`.class` entries accumulate.

Values are read with typed accessors rather than by hand:

```php
$attributes = $node->getAttributes();

$attributes->getString('title', 'Untitled');   // string|null
$attributes->getInt('width', 400);             // int|null
$attributes->getFloat('ratio');                // float|null
$attributes->getBool('open', false);           // bool
$attributes->getList('tags');                  // list<string>
$attributes->has('title');                     // bool
$attributes->toArray();                        // array<string, string|true>
```

## Unknown names: permissive or strict

With no registry the extension is permissive and parses any well-formed directive, which
is what the RFC describes. Given a registry it is strict, and an unregistered name raises
`UnknownDirective` **naming the alternatives**:

```php
use MarkdownOffice\CommonMark\Directive\Directive\DirectiveRegistry;

$environment->addExtension(new GenericDirectiveExtension(
    new DirectiveRegistry(['col', 'callout', 'badge:text'])
));

// :::columns → UnknownDirective:
//   Unknown container directive "columns". Registered: badge:text, callout, col.
```

Use strict mode when a machine writes the Markdown. The alternative to an error is a
document that renders without the block it asked for and says nothing about why — which is
the worst outcome available, because nothing in the output looks wrong.

In the registry, a bare name allows every shape and `name:type` allows one. Names match
case-insensitively. Registration only checks directives that match the syntax. Even with
`badge:text` registered, `:badge` stays in the text and `:badge[]` is a directive.

## The AST

```php
$node->getName();        // 'callout', or null for a container written without one
$node->getType();        // DirectiveType::Container | Leaf | Text
$node->getLabel();       // 'Chart', or null when there is none
$node->getAttributes();  // DirectiveAttributes
$node->isContainer();    // bool
(string) $node;          // back to source form
```

`__toString()` writes source syntax. An empty inline label gives `null` from
`getLabel()` and keeps its brackets when written back as `:icon[]`.

## What is deliberately not a directive

These are left as literal text, which is the recoverable outcome:

- `Note: prose` — a colon before a space
- `3:2`, `10:30` — a colon between digits
- `status:error` — a word before the colon
- `    :::a` — four spaces of indent, which is code in CommonMark
- anything inside a fenced or indented code block

That last one is structural rather than a rule this package applies: CommonMark does not
look for new block starts inside a block that is not a container, so a `:::` inside a
fence is code before this extension is consulted.

## Where an author's attributes land

They are written under the names the author gave them:

```markdown
A :badge[X]{type=success onclick="steal()"} b
```

```html
<p>A <span data-directive="badge" type="success">X</span> b</p>
```

That is what the [official Attributes
extension](https://commonmark.thephpleague.com/2.x/extensions/attributes/) writes for the
same syntax, so a document that uses both means the same thing in both.

An event handler is dropped rather than written: an attribute whose name starts with `on`
is a script the moment it lands on a page that runs scripts. The rule is a prefix rather
than a list of names, so `only` goes with it too. So is an attribute whose name HTML does
not accept: `12` is not a name a browser reads as an attribute.

`data-directive` is reserved and carries the directive's real name; an author attribute
that would land on it is dropped rather than renamed. A consumer that wants real
attributes reads the node rather than this markup.

### The namespace is an option

A document whose author is not trusted has a reason to want an author's attributes kept
out of the page's own names:

```php
use MarkdownOffice\CommonMark\Directive\AttributeNaming;

$environment->addExtension(new GenericDirectiveExtension(
    naming: AttributeNaming::Namespaced,
));
```

```markdown namespaced
A :badge[X]{type=success onclick="steal()"} b
```

```html
<p>A <span data-directive="badge" data-type="success" data-onclick="steal()">X</span> b</p>
```

That is not tidiness. An `onclick` written into a page that later runs scripts *is* a
script, and deciding which attribute names are dangerous by keeping a list means the list
is only ever correct until someone invents an event. Namespacing needs no list to
maintain.

## Tests

```bash
composer test          # the whole suite
composer test:unit     # the value objects
composer test:feature  # parsing and rendering, end to end
composer check         # validate, audit, static analysis, tests
```

The suite is **100% covered** and analysed at **PHPStan level 9**. Every example on this page
is executed by `tests/Readme/ExamplesTest.php` and every claim in the prose by
`tests/Readme/ClaimsTest.php`, so neither can drift from the code without the build failing.

## Licence

MIT. See [LICENSE](./LICENSE).
