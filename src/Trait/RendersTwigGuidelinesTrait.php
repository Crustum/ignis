<?php
declare(strict_types=1);

namespace Crustum\Ignis\Trait;

use Cake\Core\Configure;
use Crustum\Ignis\Install\GuidelineAssist;
use Crustum\Ignis\Support\Fences;
use Crustum\Ignis\Support\GuidelineTwig;
use Crustum\Ignis\Support\RenderFailures;
use Psr\Container\ContainerInterface;
use Throwable;
use Twig\Environment;

/**
 * Renders Ignis guideline and skill Twig templates to markdown.
 */
trait RendersTwigGuidelinesTrait
{
    /**
     * Stored ignis snippet placeholders keyed by token.
     *
     * @var array<string, string>
     */
    private array $storedSnippets = [];

    /**
     * Render template content when the path uses a Twig extension.
     *
     * @param string $content Raw template content
     * @param string $path Template path
     * @param array<string, mixed> $data Additional template context
     * @return string
     */
    protected function renderContent(string $content, string $path, array $data = []): string
    {
        if (!str_ends_with($path, '.twig')) {
            return $content;
        }

        [$content, $escapes] = $this->extractTwigEscapes($content);

        $placeholders = [
            '`' => '___SINGLE_BACKTICK___',
            '<?php' => '___OPEN_PHP_TAG___',
        ];

        $content = preg_replace_callback(
            '/(?<fence>`{3,}|~{3,}).*?\k<fence>/s',
            static fn(array $matches): string => str_replace('&', '___AMPERSAND___', $matches[0]),
            $content,
        ) ?? $content;

        $content = str_replace(array_keys($placeholders), array_values($placeholders), $content);

        $twig = $this->createGuidelineTwigEnvironment($path);

        try {
            $rendered = $twig->createTemplate($content)->render([
                'assist' => $this->getGuidelineAssist(),
                ...$data,
            ]);
        } catch (Throwable) {
            $this->renderFailures()->record($path);

            return '';
        }

        $rendered = html_entity_decode((string)$rendered, ENT_QUOTES | ENT_HTML5);
        $rendered = str_replace('___AMPERSAND___', '&', $rendered);
        $rendered = str_replace(array_keys($escapes), array_values($escapes), $rendered);

        return str_replace(array_values($placeholders), array_keys($placeholders), $rendered);
    }

    /**
     * Return the shared render-failures recorder.
     *
     * Resolves from the application container when registered, falling back
     * to a fresh instance so trait consumers outside DI still work.
     *
     * @return \Crustum\Ignis\Support\RenderFailures
     */
    protected function renderFailures(): RenderFailures
    {
        $container = Configure::read('app.container');

        if ($container instanceof ContainerInterface && $container->has(RenderFailures::class)) {
            return $container->get(RenderFailures::class);
        }

        return new RenderFailures();
    }

    /**
     * Extract escaped Twig sequences to placeholders before rendering.
     *
     * Authors document Twig syntax with `@{{ }}`, `@{% %}`, and `@@name`;
     * without extraction Twig would silently evaluate or drop them. A match
     * stops at a blank line or a fence so an escape in prose cannot swallow
     * a later code block. Placeholders restore the sequence minus the `@`.
     * Native `{% verbatim %}` blocks are left for Twig itself to preserve.
     *
     * @param string $content Raw template content
     * @return array{string, array<string, string>}
     */
    protected function extractTwigEscapes(string $content): array
    {
        $escapes = [];
        $skipVerbatim = '\{%\s*verbatim\s*%\}.*?\{%\s*endverbatim\s*%\}(*SKIP)(*FAIL)|';
        $bounded = '(?:(?!\n[ \t]*\n|\n[ \t]*`{3,}|\n[ \t]*~{3,}).)*?';

        $patterns = [
            '/' . $skipVerbatim . '(?<!@)@\{\{' . $bounded . '\}\}/s',
            '/' . $skipVerbatim . '(?<!@)@\{%' . $bounded . '%\}/s',
            '/' . $skipVerbatim . '(?<!@)@(?:\{\{|\{%)/s',
            '/' . $skipVerbatim . '(?<![\w@])@@(?=\w)/s',
        ];

        foreach ($patterns as $pattern) {
            $content = preg_replace_callback(
                $pattern,
                function (array $matches) use (&$escapes): string {
                    $placeholder = '___TWIG_ESCAPE_' . count($escapes) . '___';
                    $escapes[$placeholder] = substr($matches[0], 1);

                    return $placeholder;
                },
                $content,
            ) ?? $content;
        }

        return [$content, $escapes];
    }

    /**
     * Replace ignis snippet directives with placeholders before Twig rendering.
     *
     * @param string $content Raw template content
     * @return string
     */
    protected function processIgnisSnippets(string $content): string
    {
        return preg_replace_callback(
            '/(?<!@)@ignissnippet\(\s*(?P<nameQuote>[\'"])(?P<name>[^\1]*?)\1(?:\s*,\s*(?P<langQuote>[\'"])(?P<lang>[^\3]*?)\3)?\s*\)(?P<content>.*?)@endignissnippet/s',
            function (array $matches): string {
                $name = $matches['name'];
                $lang = empty($matches['lang']) ? 'html' : $matches['lang'];
                $snippetContent = trim($matches['content']);
                $placeholder = '___IGNIS_SNIPPET_' . count($this->storedSnippets) . '___';

                $this->storedSnippets[$placeholder] = '<!-- ' . $name . ' -->' . "\n"
                    . '```' . $lang . "\n" . $snippetContent . "\n" . '```' . "\n\n";

                return $placeholder;
            },
            $content,
        ) ?? $content;
    }

    /**
     * Mark `@scoped` blocks with sentinels before Twig rendering.
     *
     * @param string $content Raw template content
     * @return string
     */
    protected function markScopedBlocks(string $content): string
    {
        return Fences::outside($content, function (string $markdown): string {
            $marked = preg_replace_callback(
                '/(?<!@)@scoped\(\s*(?P<paths>\[(?:[\s,]|\'[^\']*\'|"[^"]*")*\])\s*\)/s',
                fn(array $matches): string => '___SCOPED_START_' . base64_encode((string)json_encode($this->parseScopedPaths($matches['paths']))) . '___',
                $markdown,
            ) ?? $markdown;

            return preg_replace('/(?<!@)@endscoped/', '___SCOPED_END___', $marked) ?? $marked;
        });
    }

    /**
     * Extract `@scoped` blocks from rendered content.
     *
     * @param string $content Rendered content with scoped sentinels
     * @param bool $remove Whether to strip scoped bodies from content
     * @return array{content: string, blocks: array<int, array{paths: array<int, string>, body: string}>}
     */
    protected function extractScopedBlocks(string $content, bool $remove): array
    {
        $blocks = [];

        $matched = preg_match_all(
            '/___SCOPED_START_(?P<paths>[A-Za-z0-9+\/=]*)___|___SCOPED_END___/',
            $content,
            $tokens,
            PREG_OFFSET_CAPTURE | PREG_SET_ORDER,
        );

        if ($matched === false || $matched === 0) {
            return ['content' => $this->stripScopedSentinels($content), 'blocks' => []];
        }

        $result = '';
        $cursor = 0;
        $depth = 0;
        $bodyStart = 0;
        $blockPaths = [];
        $nested = false;

        foreach ($tokens as $token) {
            $text = $token[0][0];
            $offset = $token[0][1];

            if (str_starts_with($text, '___SCOPED_START_')) {
                if ($depth === 0) {
                    $result .= substr($content, $cursor, $offset - $cursor);
                    $cursor = $offset;
                    $bodyStart = $offset + strlen($text);
                    $blockPaths = $this->decodeScopedPaths($token['paths'][0]);
                    $nested = false;
                } else {
                    $nested = true;
                }

                $depth++;

                continue;
            }

            if ($depth === 0) {
                continue;
            }

            $depth--;

            if ($depth !== 0) {
                continue;
            }

            $body = $this->stripScopedSentinels(substr($content, $bodyStart, $offset - $bodyStart));

            if ($nested || $blockPaths === []) {
                $result .= $body;
            } else {
                $blocks[] = ['paths' => $blockPaths, 'body' => trim((string)$body)];
                $result .= $remove ? '' : $body;
            }

            $cursor = $offset + strlen($text);
        }

        $result .= substr($content, $cursor);

        return ['content' => $this->stripScopedSentinels($result), 'blocks' => $blocks];
    }

    /**
     * Strip scoped sentinel markers from content.
     *
     * @param string $content Content with sentinels
     * @return string
     */
    protected function stripScopedSentinels(string $content): string
    {
        return preg_replace('/___SCOPED_(?:START_[A-Za-z0-9+\/=]*|END)___/', '', $content) ?? $content;
    }

    /**
     * Decode scoped path list from a sentinel payload.
     *
     * @param string $encoded Base64 JSON payload
     * @return array<int, string>
     */
    protected function decodeScopedPaths(string $encoded): array
    {
        $decoded = json_decode(base64_decode($encoded, true) ?: '', true);

        return array_values(array_filter(is_array($decoded) ? $decoded : [], is_string(...)));
    }

    /**
     * Parse path globs from a `@scoped([...])` expression.
     *
     * @param string $expression Scoped paths expression
     * @return array<int, string>
     */
    protected function parseScopedPaths(string $expression): array
    {
        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $expression, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Render a Twig guideline or skill file to markdown.
     *
     * @param string $twigPath Absolute Twig template path
     * @param array<string, mixed> $data Additional template context
     * @param bool $stripScoped Whether to strip scoped blocks from content
     * @return string
     */
    protected function renderTwigFile(string $twigPath, array $data = [], bool $stripScoped = false): string
    {
        return $this->renderTwigFileWithScopedBlocks($twigPath, $data, $stripScoped)['content'];
    }

    /**
     * Render a Twig file and return content plus extracted scoped blocks.
     *
     * @param string $twigPath Absolute Twig template path
     * @param array<string, mixed> $data Additional template context
     * @param bool $stripScoped Whether to strip scoped blocks from content
     * @return array{content: string, blocks: array<int, array{paths: array<int, string>, body: string}>}
     */
    protected function renderTwigFileWithScopedBlocks(string $twigPath, array $data = [], bool $stripScoped = false): array
    {
        if (!is_file($twigPath)) {
            return ['content' => '', 'blocks' => []];
        }

        $content = file_get_contents($twigPath);

        if ($content === false) {
            return ['content' => '', 'blocks' => []];
        }

        return $this->renderTwigStringWithScopedBlocks($content, $twigPath, $data, $stripScoped);
    }

    /**
     * Render Twig string content and return content plus extracted scoped blocks.
     *
     * @param string $content Raw template content
     * @param string $path Template path
     * @param array<string, mixed> $data Additional template context
     * @param bool $stripScoped Whether to strip scoped blocks from content
     * @return array{content: string, blocks: array<int, array{paths: array<int, string>, body: string}>}
     */
    protected function renderTwigStringWithScopedBlocks(
        string $content,
        string $path,
        array $data = [],
        bool $stripScoped = false,
    ): array {
        $content = $this->processIgnisSnippets($content);
        $content = $this->markScopedBlocks($content);

        $rendered = $this->renderContent($content, $path, $data);
        $rendered = str_replace(array_keys($this->storedSnippets), array_values($this->storedSnippets), $rendered);

        $this->storedSnippets = [];

        return $this->extractScopedBlocks($rendered, $stripScoped);
    }

    /**
     * Return the assist instance injected into Twig templates.
     *
     * @return \Crustum\Ignis\Install\GuidelineAssist
     */
    abstract protected function getGuidelineAssist(): GuidelineAssist;

    /**
     * Create a Twig environment scoped to the template directory.
     *
     * @param string $path Absolute template path
     * @return \Twig\Environment
     */
    protected function createGuidelineTwigEnvironment(string $path): Environment
    {
        return GuidelineTwig::create(dirname($path));
    }
}
