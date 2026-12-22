---
term: "Front matter"
aliases: ["frontmatter", "yaml header", "hlavicka suboru"]
translation: "front-matter"
---

Front matter is the block between the two `---` lines at the top of a markdown
file.
It carries the metadata of an article or a term: title, date, tags, category
and the publication flag.

`MarkdownRenderer::extractFrontMatter()` parses it, so an article and a term
read their header by the same rule.

## Example

`MarkdownRenderer::extractFrontMatter()` in
`src/Modules/Markdown/Application/Services/MarkdownRenderer.php` splits the
header from the body and reads its keys:

```php
    public function extractFrontMatter(string $markdown): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $meta = [];
        $body = [];

        if ('---' === trim($lines[0])) {
            $i = 1;
            $inMeta = true;
            $count = count($lines);

            while ($i < $count) {
                $line = $lines[$i];

                if ($inMeta && '---' === trim($line)) {
                    $inMeta = false;
                    $i++;

                    continue;
                }

                // Keys may carry hyphens (series-part, author-email, …).
                if ($inMeta && 1 === preg_match('/^([a-zA-Z_][a-zA-Z0-9_-]*):\s*(.*)$/', $line, $match)) {
                    $value = trim($match[2]);

                    if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
                        $meta[$match[1]] = array_values(array_filter(
                            array_map(
                                static fn (string $part): string => trim(stripslashes($part), " \t\"'"),
                                explode(',', substr($value, 1, -1)),
                            ),
                            static fn (string $part): bool => '' !== $part,
                        ));
                    } elseif (in_array(strtolower($value), ['true', 'false'], true)) {
                        $meta[$match[1]] = 'true' === strtolower($value);
                    } else {
                        $meta[$match[1]] = trim(stripslashes($value), " \t\"'");
                    }
                }

                if (!$inMeta) {
                    $body[] = $line;
                }
                $i++;
            }
        } else {
            $body = $lines;
        }

        return ['meta' => $meta, 'body' => implode("\n", $body)];
    }
```
