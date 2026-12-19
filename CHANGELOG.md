# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this package adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.5.0] - 2026-12-19

### Changed

- The minimum version of `league/commonmark` is now 2.10.15. PHP 8.2 remains supported.
- **Breaking change.** Inline directives require brackets around the label, even when
  the label is empty. This keeps `:D`, `:p` and words such as `:this` in ordinary text
  and out of the directive registry. To keep an inline directive, change `:icon` to
  `:icon[]`, `:icon{size=2}` to `:icon[]{size=2}` and `:badge.red` to `:badge[].red`.
  Leaf directives such as `::toc` and container directives keep their existing syntax.
  [#13](https://github.com/markdown-office/commonmark-generic-directives/issues/13)
- `DirectiveInline::__toString()` now writes the brackets for an empty label, so that
  parsing the result produces a directive again.

### Fixed

- The label in `:count[0]` now survives both `getLabel()` and conversion back to Markdown.
- **A container kept the indentation of its body from the blocks inside it.** It stepped
  past the spaces at the start of every line before looking for its closing fence, so
  those spaces were gone by the time the blocks inside read the line. A line of code lost
  its indent, four spaces of indent made a paragraph rather than an indented code block,
  and a list item's continuation fell out of the item. The fence is now looked for without
  moving the cursor. Inside a list, the four-column code threshold starts at the item's
  content column. After `- a`, a fence indented by four spaces closes the directive,
  while one indented by six stays in the item.
- **A `:::` in a code fence or an HTML comment closed the container around it.** A container
  is asked about a line before the blocks inside it are, so a fence that was the content of
  a code block reached the container first: the code block was cut short, its own closing
  fence opened a new one, and that one ran to the end of the document. The container now
  checks whether the line reaches the code or HTML block before asking it to take the
  line. A fence outside the block's quote or list item still closes the container, as
  does a fence after a comment that has ended.

## [0.4.0] - 2026-11-18

### Changed

- **The label of a text directive is parsed as inline Markdown.** `:badge[**now**]` carries a
  bold run rather than four asterisks, which is what the RFC asks for: the content of an
  inline directive "may be further inline markdown elements to be interpreted". The string
  the author wrote is kept beside the parsed form — `getLabel()` still answers with it and
  `__toString()` still writes the directive back to its source — so a consumer that wants
  the text and a consumer that wants the markup are both served.

### Notes

- The parse is a second pass. CommonMark's inline engine appends into the paragraph it was
  given and offers no way for a parser to claim the rest of a run, so the label is parsed
  on its own and the nodes it makes are moved into the directive.
- A directive written in a label is content rather than a directive. A label holds no
  brackets, so a directive written there could carry no label of its own and would draw as
  an empty span: `:badge[see :other]` is the text "see :other".
- A label holds no brackets, so it holds no link in the bracket form. A label that holds a
  bracket is not a label at all: the directive ends at its name and `[text](url)` is written
  as ordinary Markdown.
- Raw HTML in a label is written as the text it is. A label is Markdown, and the package
  does not let an author's text become markup in one. An autolink is Markdown and not raw
  HTML, so it stays the link it is.
- The label of a leaf and of a container is still text. Neither is content: one is the
  alternative text of a picture and the other a title.

## [0.3.1] - 2026-10-30

### Fixed

- The inline parser's comment claimed that a directive name was case-sensitive, and that
  `Note` and `note` were different things. The registry has always folded the case, so the
  two were one directive all along and the comment said otherwise. It says what is true now:
  the registry decides which directive a name means, and the `DirectiveSyntax::NAME` the
  block and inline parsers share is what keeps them accepting the same names. The behaviour
  is unchanged.

## [0.3.0] - 2026-10-26

### Changed

- **The default renderer writes an author's attributes under the names the author gave
  them.** `{type=info}` is now `type="info"` rather than `data-type="info"`, and
  `{#lead .terse}` is `id="lead" class="terse"`. This is what the official Attributes
  extension writes for the same syntax, so a document that uses both means the same
  thing in both. An attribute whose name starts with `on` is dropped rather than
  written, as that extension does it, and so is one whose name HTML does not accept.
  The `data-` namespace is still there: `AttributeNaming::Namespaced` asks for it.

### Added

- `AttributeNaming` — where an author's attributes land in the HTML the default renderer
  writes. `AsWritten` is the default; `Namespaced` is the `data-` namespace.

### Fixed

- A container nested inside another one through a blockquote could not be closed. The
  nested container counted itself against the outermost directive container, but told
  only its own parent when it closed, so the count stayed one high and the outer fence
  was never honoured again — the rest of the document was swallowed as its body.
- An attribute whose name is all digits was renamed. PHP casts a numeric-string array
  key to an integer, and `mergedWith()` merged with `array_merge()`, which renumbers
  those: `{12=twelve}` came back out as `data-0="twelve"`. Where the integer key then
  reached the renderer it was a fatal `TypeError` rather than an attribute.
- `__toString()` no longer writes a `\"` the parser cannot read back. A value holding a
  double quote came out as `a \` plus an extra `hi` attribute; the writer now picks the
  quote the value does not contain, which is the form the README documents for it.

## [0.2.0] - 2026-10-13

### Fixed

- A fence tail that leaked into a paragraph became a text directive. The guard read the
  character two positions back, which is the colon before a space, so `text x::badge[y] more`
  parsed as a directive and `Note: :badge[x] more` did not. Both are now what they look like:
  the tail is text, and the directive after a prose colon is a directive.

### Added

- The parts of a block directive may be spaced out for readability, as the RFC has them:
  `:: name`, `:::eval [label] {.python}`.
- A container may be written without a name. `::: {.myClass}` falls back to a div, which is
  what the RFC says a nameless directive does. A line of colons on its own still closes a
  container rather than opening one, so an opener has to have something else on its line.
- Non-significant colons at the end of the opening line, so
  `:::::::::::: SPOILER :::::::::::::` opens the container it looks like it opens. They do
  not count towards the fence it closes on.

### Changed

- `DirectiveBlock::getName()` returns `?string`. A container written without a name has
  none, and the RFC's fallback is a div rather than a directive called `div`.
- `DirectiveRegistry::assertKnown()` takes `?string` and accepts a nameless directive: a
  registry lists names, and there is no name for it to be missing.
- The default renderer leaves `data-directive` off a container with no name rather than
  writing it empty. The key stays reserved, so an author attribute still cannot name an
  element that has no name.

## [0.1.0] - 2026-10-11

### Added

- `GenericDirectiveExtension` — the Generic Directives RFC for league/commonmark 2.x:
  container (`:::`), leaf (`::`) and text (`:`) directives.
- `DirectiveSyntax` — the grammar in one place, so the block and inline parsers cannot
  come to accept different names.
- `DirectiveAttributes` — the `{…}` of a directive, with `key=value`, quoted values,
  bare booleans, `#id` and `.class` shorthands, and typed accessors.
- `DirectiveRegistry` — optional strict mode. Given the names that exist, an unknown one
  raises `UnknownDirective` naming the alternatives instead of being silently ignored.
- `DirectiveBlock` and `DirectiveInline` — the AST nodes, each carrying name, type,
  attributes and label, and each with a `__toString()` that round-trips to source.
- `DirectiveRenderer` — a default HTML renderer that reproduces every attribute in the
  `data-` namespace, so an author-supplied `onclick` cannot become a script.

### Notes

- A `:::` inside a fenced or indented code block stays code. That is structural —
  CommonMark does not look for new block starts inside a non-container block — and is
  not something this package arranges.
- A directive label is kept as text rather than parsed as inline Markdown, because
  CommonMark's inline engine offers no way for a parser to claim the rest of a run.
- A container closes on a line of at least as many colons as it opened with, so a body
  can show a nested container by opening its own with four.

[0.1.0]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.1.0
[0.2.0]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.2.0
[0.3.0]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.3.0
[0.3.1]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.3.1
[0.4.0]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.4.0
[0.5.0]: https://github.com/markdown-office/commonmark-generic-directives/releases/tag/v0.5.0
