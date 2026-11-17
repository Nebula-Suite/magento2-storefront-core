<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit\Support;

/**
 * The `$block` a template sees under TierRendering: block data through getData() and the magic
 * getters, child HTML from the `child_html` data key, and a layout whose created blocks render
 * partials through the trait.
 */
final class TierTemplateBlock
{
    /**
     * @param array<string, mixed> $data
     * @param \Closure(string, array<string, mixed>): string $renderPartial
     * @param \Closure(string): (string|false)|null $resolve template id to file, false when none
     */
    public function __construct(
        private readonly array $data,
        private readonly \Closure $renderPartial,
        private readonly ?\Closure $resolve = null
    ) {
    }

    /**
     * The file a template id resolves to, false when it does not exist, as Template::getTemplateFile().
     *
     * @param string $template
     * @return string|false
     */
    public function getTemplateFile(string $template): string|false
    {
        return $this->resolve ? ($this->resolve)($template) : false;
    }

    /**
     * Stands in for rendering the resolved file, so a test sees that a template delegated.
     *
     * @param string $file
     * @return string
     */
    public function fetchView(string $file): string
    {
        return '<!-- fetched:' . basename($file) . ' -->';
    }

    /**
     * @param string $key
     * @return mixed
     */
    public function getData(string $key = ''): mixed
    {
        return $key === '' ? $this->data : ($this->data[$key] ?? null);
    }

    /**
     * @param string $alias
     * @return string
     */
    public function getChildHtml(string $alias = ''): string
    {
        $children = $this->data['child_html'] ?? [];

        return is_array($children) ? (string) ($children[$alias] ?? '') : '';
    }

    /**
     * A layout whose createBlock() returns a partial renderer, whatever class is asked for.
     *
     * @return object
     */
    public function getLayout(): object
    {
        $render = $this->renderPartial;

        return new class ($render) {
            /**
             * @param \Closure(string, array<string, mixed>): string $render
             */
            public function __construct(private readonly \Closure $render)
            {
            }

            /**
             * @param string $type
             * @return object
             */
            public function createBlock(string $type): object
            {
                $render = $this->render;

                return new class ($render) {
                    /**
                     * @param \Closure(string, array<string, mixed>): string $render
                     */
                    public function __construct(private readonly \Closure $render)
                    {
                    }

                    /**
                     * @param string $template
                     * @param array<string, mixed> $data
                     * @return string
                     */
                    public function render(string $template, array $data = []): string
                    {
                        return ($this->render)($template, $data);
                    }
                };
            }
        };
    }

    /**
     * getFooBar() reads the `foo_bar` data key, as Magento's DataObject does.
     *
     * @param string $method
     * @param array<int, mixed> $args
     * @return mixed
     */
    public function __call(string $method, array $args): mixed
    {
        if (!str_starts_with($method, 'get')) {
            throw new \BadMethodCallException($method . ' is not supported by the test block.');
        }
        $key = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', substr($method, 3)));

        return $this->data[$key] ?? null;
    }
}
