# Changelog

All notable changes to `biztecheg/easy-pdf-word` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.6.0] - 2026-12-07

### Security

- Images with more pixels than the new `images.max_pixels` setting (25 million by default) are left out with a warning, before an engine or GD decodes them. The size is read from the image's header. A 1 KB BMP or a 1 MB PNG can say it is 20000 x 20000 pixels; decoding it took 400 MB to 2.7 GB, and GD's memory is outside PHP's `memory_limit`, so rich text, a cell overlay or a watermark image from user data could take the server's memory. `null` turns the limit off.
- A rich-text block keeps at most 100 images (`HtmlSanitizer::MAX_IMAGES`); the others are dropped before their source is checked, so one block cannot make the server fetch or decode thousands of them.
- A cell overlay's stamp is redrawn at a lower resolution when its size and offset would make a canvas over 16 million pixels (a 600 x 600 mm canvas at 300 dpi was 200 MB while drawn). Usual stamps keep 300 dpi.

## [1.5.0] - 2026-10-28

### Added

- A `temp_dir` setting: Word files, .docx templates (with PhpWord's own temp files, whose global setting is set back afterwards), ZIP files and Chromium write their temp files there instead of the system's temp folder, which shared hosting shares with other accounts. The folder is created when missing. Unset, nothing changes. mPDF keeps `pdf.drivers.mpdf.temp_dir`.

## [1.4.0] - 2026-10-28

### Added

- Builder runs take `underline`, `strike` and `link` (http, https and mailto only, as in rich text), in PDF and Word. A link is underlined, in Word's link blue unless the run has a colour.
- A run's `background` reaches Word too, as run shading, which takes any colour.
- A run's `font` works in PDF when it names a registered font; other names are left out and reported through `warn`. In Word a registered font becomes its new `word` name (`'word' => 'Amiri'` in the font's entry), or the Word font; other names are kept as before.
- A cell's `link` makes the cell's text a link.
- Table borders: `borders` takes `'rows'` (the default, as `true`), `'grid'` (every side of every cell) or `'none'` (as `false`), and `border_width` sets their width in points, in PDF and Word.
- Table and cell `padding` (mm) and `valign` (`top`, `middle`, `bottom`); a row's `style` takes them too.
- `keep_together => true` keeps a table on one page: `page-break-inside: avoid` in PDF, and every row kept with the next in Word.
- A builder table cell's `rowspan` merges it with the cells below, written the HTML way (the rows below leave out the cells it covers): a `rowspan` attribute in PDF, `vMerge` in Word.
- A table cell's `overlay` draws a stamp over the cell, behind its text: `['image' => $stamp, 'width' => 35, 'height' => 35, 'offset' => [start, down], 'stretch' => false]`, in mm from the cell's start-top corner. PDF: the cell's background, redrawn with GD at 300 dpi with the offset as transparent space, so mPDF and Chromium place it alike (it stays inside the cell). Word: a floating image behind the text in the cell's first paragraph, placed from the cell and mirrored in RTL. The image follows the document's image rules; SVG stamps are left out and reported through `warn`.
- `->watermarkImage($source, ['opacity' => 0.15, 'width' => 140])`: an image in the middle of every page, in PDF and Word. mPDF uses its watermark image; Chromium and Gotenberg get a fixed image at that opacity; Word gets a header watermark (a header is added when the document has none, and the first page's header gets it too), faded with GD because Word images have no opacity. The image follows the document's image rules; an SVG is left out of Word files with a `warn`. `PdfOptions` gains `watermarkImage`.
- `Document::blocks()` gives the body blocks without rendering (a `make()` document's, or a template's `layout.php`/`word.php` run with its data; none for views, HTML and `word.docx` templates), and `Document::text()` the text of the headers and footers, then of the body: table cells joined with tabs and rows with new lines, rich text reduced to its text. `Doc::make()->blocks()` used to throw `BadMethodCallException`.
- A `list($items, ['ordered' => true, 'start' => 1])` builder block: numbered or bulleted, with sub-lists, in PDF (`ol`/`ul`) and Word (a numbering style per list and list paragraphs, right to left in RTL documents). An item is a string, a run, a list of runs, or `[item, [sub-items]]`; sub-lists are numbered like their list. Numbers follow `->numerals('arabic')`. Rich text and the list block share their Word numbering levels.

### Changed

- The bundled quotation template writes its terms as a numbered list instead of paragraphs starting "1. ".
- `Support\Color::hex()` and `tint()` read the 148 CSS colour names, so `'color' => 'red'` works in Word as it does in PDF, and rich text keeps `color: red`. Other words still give null.

## [1.3.0] - 2026-10-28

### Added

- `Support\HtmlSanitizer` cleans HTML from a rich-text editor (TipTap, CKEditor) for documents: it keeps text, headings, lists, quotes, links, tables and images with a short list of styles (colours, alignment, direction, bold, italic, underline and strike-through, table widths), and removes scripts, event attributes, other styles and links that are not http, https or mailto. Its output is well-formed XHTML in one shape for the PDF and Word renderers. Input is limited to 256 KB, 20 levels of nesting and tables of 200 rows and 20 columns, and the cuts are reported through `warn`.
- `DocumentBuilder::row($cells, $options)` builds a table row with options: `style` (bold, italic, size, color, background, align, border for every cell; a cell's own style wins), `total` (bold, with a line above it; several rows can be totals) and `keep_with_next` (the row stays on one page with the next one, in PDF and Word). Rows that are not `row()` objects, including rows built from records, are read as before. It is a static helper: `Doc::make()->row()` throws `BadMethodCallException` instead of doing nothing.
- The `richText($html, ['font_size' => 10])` builder block adds HTML from a rich-text editor, cleaned by `HtmlSanitizer`, to a document built in code. It keeps its formatting in the document's direction and numerals, with the builder's heading sizes (`h4` included) and tables with borders around every cell, in PDF and in Word. In Word: paragraphs and headings right to left with their alignment kept, Arabic runs marked right to left, lists numbered from the right (a bulleted list inside a numbered one keeps its bullets), indented quotes, `colspan` and `rowspan` (merged cells), links, underline, strike-through, highlight and images, through PhpWord's HTML parser. Its images go through the document's image rules, and only data URIs and URLs are accepted: users cannot point at files on the server; in Word, SVG is left out, WebP and BMP become PNG, and nothing is left in the temp folder. If PhpWord fails on a block, its text is written as plain paragraphs and `warn` is told.
- `DocContext::warn()` sends a message to the document's `warn` handler; `PdfOptions::contentWidth()` gives the width of the page's text in mm.
- Headers and footers built from blocks: `header()` and `footer()` take a closure, `fn (DocumentBuilder $h) => $h->table(...)`, as well as HTML. Blocks (`paragraph`, `table`, `image`, `line`, `spacer`) render the same in PDF and Word, so a letterhead with a logo works in Word files too, where HTML headers become one line of text. Their images follow the document's image rules, and `{page}` and `{pages}` become Word page fields. With mPDF, a block header taller than the margin pushes the body down.
- `firstPageHeader()` and `firstPageFooter()` give the first page its own header and footer, or none with `null`, in mPDF and Word. Chromium and Gotenberg report through `warn` that they give every page the same ones.
- `headerDistance()` and `footerDistance()` set the distance from the page edge to the header and footer, in mm.
- Templates can build their headers and footers in code: `header.layout.php`, `footer.layout.php`, `first-header.layout.php` and `first-footer.layout.php`, each returning `fn (DocumentBuilder $h, array $data, DocContext $doc)`. In PDFs, `header.html.php` and `footer.html.php` win over them, so existing templates render as before; in Word the layouts win.
- `PdfOptions` gains `firstHeader`, `firstFooter`, `headerDistance`, `footerDistance` and `fitHeaders`, and `hasFirstPage()`. Engines that do not know them keep working with `header` and `footer`.

### Changed

- mPDF 8.2.4 is the lowest supported version (`conflict` with `<8.2.4`): it is the first to keep a table row with the next one.

## [1.2.0] - 2026-10-13

### Added

- Turkish: the twelve bundled templates in Turkish (`->locale('tr')`), with Turkish dates (08.10.2026), numbers (1.250,50), month and day names, and amounts in words ("Yalnız bin iki yüz elli Türk Lirası ve 50/100").
- Language files in `resources/lang/{language}.json` (month and day names, date and number formats, list separator, currency labels and the wording of amounts in words), read by `Support\Language`. `Language::addPath()` adds a folder with more languages or keys that replace the bundled ones.
- Template labels can be `lang/{locale}.json` files; a `lang/{locale}.php` file next to one wins over its keys.
- `$doc->date()` writes a date in the language's format, `$doc->language()` reads a key of the language file, `$doc->join()` joins values with the language's list separator and `$doc->ucfirst()` capitalises any first letter (Turkish "i" as "İ").

### Changed

- The bundled templates' labels moved from `lang/*.php` to `lang/*.json`. Copies of the templates with `.php` labels keep working.
- `number()`, `numberText()` and `rate()` use the language's decimal and thousands separators; Arabic and English are unchanged.
- Currency labels (ج.م, ر.س) follow the document's language instead of its direction, so a Persian or Hebrew document no longer gets the Arabic labels.

### Fixed

- Lists in Word placeholders were joined with the Arabic comma in every language; they use the language's separator.
- Contract labels capitalised with `ucfirst()` left a non-ASCII first letter small.

## [1.1.0] - 2026-10-13

### Security

- An SVG image inside a data URI that claimed another type (`data:image/png;base64,...`) skipped the SVG check, and mPDF then fetched the URLs and read the local images it pointed to, outside `images.paths` and `images.remote`. Data URIs are now checked by their content and rebuilt with their real type.
- mPDF downloaded images from allowed hosts itself, so an SVG uploaded to such a host reached it unchecked. Allowed image URLs are now fetched by the library for every engine (no redirects, 10 seconds, 10 MB) and checked like local files. Word image downloads got the same 10 MB limit.

### Added

- The `warn` callback (`error_log()` by default) is told when an image is left out because its folder is not in `images.paths` or its host is not in `images.remote`.

### Changed

- The template validator matches Laravel in four more cases: `required_if` does not apply when the other field is missing, `in` no longer accepts `false` for `0`, `date_format` accepts any of the formats it lists, and `after_or_equal` refuses values that are not dates. The `required_if` and `gt` messages are worded as Laravel words them.
- Arabic locales with a region (`ar_SY`, `ar_IQ`, `ar_LB`) use their own month names with ext-intl: أيلول instead of سبتمبر, as the Laravel package did before 1.4.
- Error messages name the plain PHP setting (`pdf.drivers.gotenberg.url`) or method (`extend()`, `make()`), with the Laravel form after it.
- Composer refuses to install this package next to `biztecheg/laravel-easy-pdf-word` older than 1.4, which still held the same classes.

### Fixed

- `send()` dropped the end of the file when something had been printed before it into an output buffer (php-fpm's `output_buffering`): the stray output went first and `Content-Length` cut the file short. Buffered output is now discarded before the file is sent.
- `->word()` without the zip extension failed only when the file was read, with `Class "ZipArchive" not found`; it now says at once that Word files need ext-zip.
- The English receipt without ext-intl showed an empty "The sum of" row; the row is left out.
- Control characters in a file name (a NUL byte in a ZIP entry name) are removed, and the Latin fallback download name writes one `_` per letter instead of one per byte when neither intl nor iconv is installed.

## [1.0.1] - 2026-10-11

### Fixed

- Files sent to the browser with an Arabic name got a fallback name of question marks (`??????-1024.pdf`) for old clients. With ext-intl the fallback is now written in Latin letters (`fatwrt-1024.pdf`), as in the Laravel package; without it, the unknown letters become `_`.

## [1.0.0] - 2026-10-11

### Added

- First release of the framework-free core of [biztecheg/laravel-easy-pdf-word](https://github.com/BiztechEG/laravel-easy-pdf-word), split out with its git history. Everything that does not need Laravel lives here, under the same `BiztechEG\EasyPdfWord\` namespace, so code written for the Laravel package keeps working.
- `EasyPdfWord::create($config)` makes documents in plain PHP: the twelve bundled templates, your own templates and plain PHP views, HTML, and documents built in code, as PDF and Word files that can be saved, sent to the browser or zipped.
- The Arabic helpers (tafqeet, Hijri dates, numerals, direction), the ZATCA QR, the bundled fonts, the mPDF, Browsershot and Gotenberg engines with fallback, watermarks and passwords, and a template data validator with Laravel's rules and messages.
