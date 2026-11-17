/**
 * nft-core's own Alpine components, shipped the way any module ships them: plain ES2022, no build.
 */
if (!window.__nftCoreModuleReady) {
    window.__nftCoreModuleReady = true;

    document.addEventListener('alpine:init', () => {
        const { Alpine } = window;

        /**
         * The editorial grid tile's rotation. The server renders every listed block as a stacked
         * layer (see .nft-grid-tile--stack), the first marked active. This marks one at random on
         * each page view, so the cached HTML stays one entry per category. Without JavaScript the
         * first block shows.
         */
        Alpine.data('nftGridTile', () => ({
            /**
             * Moves the active mark to a random block.
             *
             * @returns {void}
             */
            init() {
                const blocks = Array.from(this.$el.children);
                blocks.forEach((block) => block.toggleAttribute('data-active', false));
                blocks[Math.floor(Math.random() * blocks.length)].toggleAttribute('data-active', true);
            },
        }));
    });

    /**
     * Publishes the sticky header's measurements for module.css: --nft-header-inset, the height of
     * the rows above the header bar (they scroll away), and --nft-header-stuck, what stays on screen.
     * Only when the skin sets the `header-position: sticky` flag.
     *
     * @returns {void}
     */
    const measureStickyHeader = () => {
        const root = document.documentElement;
        /** @type {HTMLElement|null} */
        const header = document.querySelector('.page-header');
        if (root.dataset.nftFlagHeaderPosition !== 'sticky' || !header) {
            return;
        }

        /** @type {HTMLElement|null} */
        const bar = header.querySelector('[data-nav-anchor]');

        /**
         * @returns {void}
         */
        const publish = () => {
            const box = header.getBoundingClientRect();
            const inset = bar ? Math.max(0, bar.getBoundingClientRect().top - box.top) : 0;
            root.style.setProperty('--nft-header-inset', `${inset}px`);
            root.style.setProperty('--nft-header-stuck', `${box.height - inset}px`);
        };

        publish();
        new ResizeObserver(publish).observe(header);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', measureStickyHeader);
    } else {
        measureStickyHeader();
    }
}
