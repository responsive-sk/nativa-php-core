---
term: "Front matter"
aliases: ["hlavička súboru", "frontmatter", "yaml hlavička"]
translation: "front-matter"
---

Front matter je blok medzi dvoma `---` riadkami na začiatku markdown súboru.
Nesie metadáta článku alebo pojmu: názov, dátum, tagy, kategóriu a stav
publikovania.

Parsuje ho `MarkdownRenderer::extractFrontMatter()`, takže článok aj pojem
čítajú hlavičku rovnakým pravidlom.

## Príklad

Metóda `MarkdownRenderer::extractFrontMatter()` v
`src/Modules/Markdown/Application/Services/MarkdownRenderer.php` oddelí
hlavičku od tela a načíta jej kľúče:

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
