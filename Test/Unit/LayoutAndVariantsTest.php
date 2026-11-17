<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Model\LayoutDefinitionValidator;
use Nebula\NftCore\Model\Config\Source\Variant as VariantSource;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;

/**
 * The gate in front of generated layout XML, and the registry that decides which template renders a
 * component.
 *
 * The validator exists so a malformed definition fails the generate step with a sentence someone can
 * act on, rather than compiling into layout XML that is wrong at runtime — where the symptom is a
 * block that silently does not appear and the cause is three files away. That makes the MESSAGES
 * part of the contract: each one names the path it is complaining about, so a definition with forty
 * blocks says which of them is broken.
 *
 * It is also the only pure function of any size in this package — no filesystem, no cache, no
 * doubles — so what is asserted here is the rule set itself rather than a wiring.
 *
 * The variant registry is the skin registry's per-type sibling, and the difference is the whole
 * point: the DIRECTORY NAME is the authoritative type, not a field in the manifest. A file that
 * disagrees with the folder it is in loses, because the folder is what the component asked for. The
 * template path is filled in by the same convention, so a variant that ships without one still
 * resolves — and a variant whose template cannot be derived is a component that renders nothing.
 */
class LayoutAndVariantsTest extends TestCase
{
    private const THEME = 'frontend/Nebula/Nft';
    private const THEME_PATH = '/var/www/app/design/frontend/Nebula/Nft';
    private const VARIANTS = self::THEME_PATH . '/Magento_Theme/templates/variants';

    // ── a definition that is fine ──────────────────────────────────────────────────────────────

    public function testACompleteDefinitionHasNothingToSay(): void
    {
        $errors = $this->validate([
            'handle' => 'catalog_category_view',
            'module' => 'Nebula_NftCore',
            'layout' => '1column',
            'blocks' => [
                [
                    'name' => 'nft.category.banner',
                    'container' => 'content.top',
                    'template' => 'Nebula_NftCore::category/banner.phtml',
                    'arguments' => ['view_model' => ['type' => 'object', 'value' => 'Nebula\\NftCore\\ViewModel\\X']],
                    'children' => [
                        ['name' => 'nft.category.banner.inner', 'template' => 'x.phtml'],
                    ],
                ],
            ],
        ]);

        $this->assertSame([], $errors);
    }

    /** A definition with no blocks at all is valid — a handle that only sets a layout is a thing. */
    public function testAHandleWithAnEmptyBlockListIsValid(): void
    {
        $this->assertSame([], $this->validate(['handle' => 'cms_index_index', 'blocks' => []]));
    }

    // ── the definition's own fields ────────────────────────────────────────────────────────────

    /**
     * The handle is what the whole file is for, so it is required and cannot be blank. A definition
     * with an empty one compiles into layout XML nothing ever loads.
     *
     * @param mixed $handle
     */
    #[DataProvider('badHandleProvider')]
    public function testAHandleIsRequiredAndCannotBeBlank(mixed $handle): void
    {
        $definition = ['blocks' => []];
        if ($handle !== null) {
            $definition['handle'] = $handle;
        }

        $this->assertContains('handle is required and must be a non-empty string.', $this->validate($definition));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function badHandleProvider(): array
    {
        return [
            'absent' => [null],
            'empty' => [''],
            'a number' => [42],
            'an array' => [['catalog_category_view']],
        ];
    }

    #[DataProvider('optionalStringProvider')]
    public function testTheOptionalTopLevelFieldsMustBeStringsWhenPresent(string $field): void
    {
        $errors = $this->validate(['handle' => 'h', $field => ['not', 'a', 'string'], 'blocks' => []]);

        $this->assertContains($field . ' must be a string.', $errors);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function optionalStringProvider(): array
    {
        return [
            'the module' => ['module'],
            'the layout' => ['layout'],
        ];
    }

    /** Absent is fine — they are optional, and only a wrong type is an error. */
    public function testTheOptionalFieldsMayBeAbsent(): void
    {
        $this->assertSame([], $this->validate(['handle' => 'h', 'blocks' => []]));
    }

    /**
     * Missing blocks stops the walk. Everything after this reads `$definition['blocks']` as an
     * array, so continuing would turn one clear error into a fatal inside the validator.
     */
    #[DataProvider('missingBlocksProvider')]
    public function testAMissingBlockListIsTheLastThingReported(mixed $blocks): void
    {
        $definition = ['handle' => ''];
        if ($blocks !== null) {
            $definition['blocks'] = $blocks;
        }

        $errors = $this->validate($definition);

        $this->assertSame([
            'handle is required and must be a non-empty string.',
            'blocks is required and must be an array.',
        ], $errors, 'The handle error still comes first; nothing is reported after the blocks one.');
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function missingBlocksProvider(): array
    {
        return [
            'absent' => [null],
            'a string' => ['nft.block'],
            'a number' => [0],
        ];
    }

    // ── the blocks ─────────────────────────────────────────────────────────────────────────────

    /** Every error names the block it is about, so a forty-block definition says which one. */
    public function testEveryErrorNamesThePathItIsAbout(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [
                ['name' => 'ok', 'container' => 'content'],
                ['container' => 'content'],
            ],
        ]);

        $this->assertSame(['blocks[1].name is required and must be a non-empty string.'], $errors);
    }

    /** And a nested one names its whole path, not just its own index. */
    public function testANestedErrorNamesItsWholePath(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [
                [
                    'name' => 'outer',
                    'container' => 'content',
                    'children' => [['name' => 'fine'], ['name' => '']],
                ],
            ],
        ]);

        $this->assertSame(
            ['blocks[0].children[1].name is required and must be a non-empty string.'],
            $errors
        );
    }

    public function testABlockThatIsNotAnObjectIsReportedAndNotWalked(): void
    {
        $errors = $this->validate(['handle' => 'h', 'blocks' => ['nft.block']]);

        $this->assertSame(['blocks[0] must be an object.'], $errors);
    }

    /**
     * A container is required at the top level and forbidden nowhere else: a nested block is placed
     * by its parent, so demanding one there would reject every correct definition.
     */
    public function testAContainerIsRequiredOnlyAtTheTopLevel(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [
                ['name' => 'top', 'children' => [['name' => 'child']]],
            ],
        ]);

        $this->assertSame(['blocks[0].container is required for a top level block.'], $errors);
    }

    /** The type defaults to `template`, which is what most blocks are. */
    public function testAnUntypedBlockIsATemplate(): void
    {
        $this->assertSame([], $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content']],
        ]));
    }

    #[DataProvider('blockTypeProvider')]
    public function testOnlyTheThreeKnownBlockTypesAreAccepted(mixed $type, bool $valid): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'type' => $type, 'block_id' => 'x']],
        ]);

        $this->assertSame(
            $valid,
            !in_array('blocks[0].type must be one of: template, cms_block, container.', $errors, true)
        );
    }

    /**
     * @return array<string, array{0: mixed, 1: bool}>
     */
    public static function blockTypeProvider(): array
    {
        return [
            'template' => ['template', true],
            'cms_block' => ['cms_block', true],
            'container' => ['container', true],
            'something invented' => ['widget', false],
            'a number' => [1, false],
            'an array' => [['template'], false],
        ];
    }

    /** A CMS block with no id compiles into a block that renders nothing at all. */
    public function testACmsBlockMustSayWhichBlock(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'type' => 'cms_block']],
        ]);

        $this->assertContains('blocks[0].block_id is required for a cms_block.', $errors);
    }

    /** And only a CMS block needs one — a template block with no id is perfectly ordinary. */
    public function testOnlyACmsBlockNeedsABlockId(): void
    {
        $this->assertSame([], $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'type' => 'template']],
        ]));
    }

    /**
     * The string attributes are the ones that become XML attributes verbatim. A non-string among
     * them is an array being concatenated into markup.
     */
    #[DataProvider('stringAttributeProvider')]
    public function testEveryAttributeThatBecomesXmlMustBeAString(string $attribute): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', $attribute => ['x']]],
        ]);

        $this->assertContains("blocks[0].$attribute must be a string.", $errors);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function stringAttributeProvider(): array
    {
        return [
            'class' => ['class'],
            'template' => ['template'],
            'as' => ['as'],
            'before' => ['before'],
            'after' => ['after'],
            'htmlTag' => ['htmlTag'],
            'htmlClass' => ['htmlClass'],
        ];
    }

    public function testAChildListThatIsNotAListIsReportedAndNotWalked(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'children' => 'nope']],
        ]);

        $this->assertSame(['blocks[0].children must be an array.'], $errors);
    }

    // ── the arguments ──────────────────────────────────────────────────────────────────────────

    public function testAnArgumentMustDeclareAKnownType(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [[
                'name' => 'b',
                'container' => 'content',
                'arguments' => ['vm' => ['type' => 'callable', 'value' => 'x']],
            ]],
        ]);

        $this->assertSame(
            ['blocks[0].arguments.vm.type must be one of: object, string, boolean, number, array.'],
            $errors
        );
    }

    /** The type defaults to string, which is what an argument with only a value is. */
    public function testAnArgumentWithNoTypeIsAString(): void
    {
        $this->assertSame([], $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'arguments' => ['label' => ['value' => 'Hi']]]],
        ]));
    }

    /**
     * A value is required and may be anything, INCLUDING null — `array_key_exists` rather than
     * `isset`, so an argument deliberately set to null is not reported as missing.
     */
    public function testAnArgumentValueIsRequiredButMayBeNull(): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [[
                'name' => 'b',
                'container' => 'content',
                'arguments' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string', 'value' => null]],
            ]],
        ]);

        $this->assertSame(['blocks[0].arguments.a.value is required.'], $errors);
    }

    /** A scalar argument is the shorthand for a string one, and is left alone. */
    public function testAScalarArgumentIsTheShorthandAndIsAccepted(): void
    {
        $this->assertSame([], $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content', 'arguments' => ['label' => 'Hello']]],
        ]));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('argumentsShapeProvider')]
    public function testTheArgumentBlockItselfMustBeAMapOrAbsent(mixed $arguments, array $expected): void
    {
        $errors = $this->validate([
            'handle' => 'h',
            'blocks' => [['name' => 'b', 'container' => 'content'] + ($arguments === '__absent' ? [] : ['arguments' => $arguments])],
        ]);

        $this->assertSame($expected, $errors);
    }

    /**
     * @return array<string, array{0: mixed, 1: list<string>}>
     */
    public static function argumentsShapeProvider(): array
    {
        return [
            'absent' => ['__absent', []],
            'null, which is how a generator writes "none"' => [null, []],
            'a string' => ['view_model', ['blocks[0].arguments must be an object map of name to value.']],
        ];
    }

    // ── the variant registry ───────────────────────────────────────────────────────────────────

    public function testVariantsAreGroupedByTheDirectoryTheyLiveIn(): void
    {
        $registry = $this->variants([
            'card' => ['minimal.json' => ['key' => 'minimal', 'label' => 'Minimal']],
            'header' => ['centred.json' => ['key' => 'centred', 'label' => 'Centred']],
        ]);

        $this->assertSame(['minimal'], $registry->keys('card'));
        $this->assertSame(['centred'], $registry->keys('header'));
        $this->assertSame([], $registry->keys('footer'), 'A type nobody registered has no variants.');
    }

    /**
     * The directory is the authoritative type. A manifest that names a different one loses, because
     * the folder is what the component asked for — and a variant filed under the wrong type is a
     * component that renders someone else's template.
     */
    public function testTheDirectoryWinsOverATypeWrittenInTheManifest(): void
    {
        $registry = $this->variants([
            'card' => ['odd.json' => ['key' => 'odd', 'label' => 'Odd', 'type' => 'header']],
        ]);

        $this->assertSame('card', $registry->get('card', 'odd')['type']);
        $this->assertSame([], $registry->keys('header'));
    }

    /**
     * The template path is filled in by convention, so a variant that ships without one still
     * resolves — a variant with no template is a component that renders nothing.
     */
    public function testAVariantWithNoTemplateGetsTheConventionalOne(): void
    {
        $variant = $this->variants(['card' => ['minimal.json' => ['key' => 'minimal', 'label' => 'Minimal']]])
            ->get('card', 'minimal');

        $this->assertSame('Magento_Theme::variants/card/minimal.phtml', $variant['template']);
    }

    /** And one that declares its own keeps it, which is how a variant borrows another's template. */
    public function testADeclaredTemplateIsKept(): void
    {
        $variant = $this->variants([
            'card' => ['alias.json' => ['key' => 'alias', 'label' => 'Alias', 'template' => 'Vendor_Mod::other.phtml']],
        ])->get('card', 'alias');

        $this->assertSame('Vendor_Mod::other.phtml', $variant['template']);
    }

    public function testVariantsAreOrderedWithinTheirOwnType(): void
    {
        $registry = $this->variants([
            'card' => [
                'c.json' => ['key' => 'c', 'label' => 'C', 'order' => 20],
                'a.json' => ['key' => 'a', 'label' => 'A'],
                'b.json' => ['key' => 'b', 'label' => 'B', 'order' => 10],
            ],
        ]);

        $this->assertSame(['a', 'b', 'c'], $registry->keys('card'));
    }

    /**
     * @param array<string, array<string, mixed>> $files
     */
    #[DataProvider('variantDefaultProvider')]
    public function testTheDefaultVariantIsTheFlaggedOneOrTheFirst(array $files, string $type, string $expected): void
    {
        $this->assertSame($expected, $this->variants(['card' => $files])->default($type));
    }

    /**
     * @return array<string, array{0: array<string, array<string, mixed>>, 1: string, 2: string}>
     */
    public static function variantDefaultProvider(): array
    {
        return [
            'one is flagged' => [
                [
                    'a.json' => ['key' => 'a', 'label' => 'A'],
                    'z.json' => ['key' => 'z', 'label' => 'Z', 'default' => true],
                ],
                'card',
                'z',
            ],
            'none is, so the first by order wins' => [
                [
                    'b.json' => ['key' => 'b', 'label' => 'B', 'order' => 20],
                    'a.json' => ['key' => 'a', 'label' => 'A', 'order' => 10],
                ],
                'card',
                'a',
            ],
            'a type that has none' => [['a.json' => ['key' => 'a', 'label' => 'A']], 'header', ''],
        ];
    }

    /**
     * The admin select leads with an empty option, and it is not decoration: it is the only way a
     * merchant can say "I have not chosen", which is the state the active skin's `variants` block
     * fills. A select whose first option is a real variant cannot express that, so every store
     * would carry an explicit choice from the first save and no skin could ever restyle anything.
     */
    public function testTheVariantSelectLeadsWithAnEmptyOption(): void
    {
        $options = (new VariantSource(
            $this->variants(['card' => [
                'a.json' => ['key' => 'a', 'label' => 'A'],
                'b.json' => ['key' => 'b', 'label' => 'B'],
            ]]),
            'card'
        ))->toOptionArray();

        $this->assertSame('', $options[0]['value']);
        $this->assertSame(['', 'a', 'b'], array_column($options, 'value'));
    }

    /**
     * Anything in the variants root that is not a directory is not a type — and is never opened.
     * Asserting the reads rather than the result is the point: a loose file yields no variants
     * whether it is skipped or read, so only "it was not read" can tell the guard is there.
     */
    public function testLooseFilesInTheVariantsRootAreNeverOpened(): void
    {
        $registry = $this->variants(
            ['card' => ['a.json' => ['key' => 'a', 'label' => 'A']]],
            looseFiles: ['README.md', 'schema.json']
        );

        $this->assertSame(['a'], $registry->keys('card'));
        $this->assertSame(
            [self::VARIANTS, self::VARIANTS . '/card'],
            $this->directoriesRead,
            'The root and the one real type, and nothing else.'
        );
    }

    /** A bad manifest is skipped and logged, and its neighbours in the same type still load. */
    public function testABadVariantIsSkippedWithoutTakingItsTypeDown(): void
    {
        $registry = $this->variants([
            'card' => [
                'good.json' => ['key' => 'good', 'label' => 'Good'],
                'bad.json' => '{ trailing, }',
            ],
        ]);

        $this->assertSame(['good'], $registry->keys('card'));
        $this->assertCount(1, $this->warnings);
    }

    public function testAnUnknownTypeOrKeyIsNull(): void
    {
        $registry = $this->variants(['card' => ['a.json' => ['key' => 'a', 'label' => 'A']]]);

        $this->assertNull($registry->get('card', 'gone'));
        $this->assertNull($registry->get('header', 'a'));
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> every path the registry actually opened */
    private array $directoriesRead = [];

    /**
     * @param array<string, mixed> $definition
     * @return list<string>
     */
    private function validate(array $definition): array
    {
        return (new LayoutDefinitionValidator())->validate($definition);
    }

    /**
     * @param array<string, array<string, array<string, mixed>|string>> $types type => filename => manifest
     * @param list<string> $looseFiles entries in the variants root that are not directories
     */
    private function variants(array $types, array $looseFiles = []): VariantRegistry
    {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static fn (string $componentType, string $name): ?string => $componentType === ComponentRegistrar::THEME
                && $name === self::THEME ? self::THEME_PATH : null
        );

        $typeDirs = array_map(static fn (string $t): string => self::VARIANTS . '/' . $t, array_keys($types));

        $file = $this->createStub(File::class);
        $file->method('isDirectory')->willReturnCallback(
            static fn (string $path): bool => $path === self::VARIANTS || in_array($path, $typeDirs, true)
        );
        $file->method('readDirectory')->willReturnCallback(
            function (string $path) use ($types, $typeDirs, $looseFiles): array {
                $this->directoriesRead[] = $path;

                if ($path === self::VARIANTS) {
                    return array_merge(
                        $typeDirs,
                        array_map(static fn (string $f): string => self::VARIANTS . '/' . $f, $looseFiles)
                    );
                }

                $type = basename($path);

                return array_map(
                    static fn (string $name): string => $path . '/' . $name,
                    array_keys($types[$type] ?? [])
                );
            }
        );
        $file->method('fileGetContents')->willReturnCallback(
            static function (string $path) use ($types): string {
                $content = $types[basename(dirname($path))][basename($path)] ?? null;

                return is_string($content) ? $content : (string) json_encode($content);
            }
        );

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('unserialize')->willReturnCallback(
            static function (string $value): mixed {
                $decoded = json_decode($value, true);
                if ($decoded === null && $value !== 'null') {
                    throw new \InvalidArgumentException('Unable to unserialize value.');
                }

                return $decoded;
            }
        );
        $serializer->method('serialize')->willReturnCallback(
            static fn (mixed $value): string => (string) json_encode($value)
        );

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturn(false);
        $cache->method('save')->willReturn(true);

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->warnings[] = (string) $message;
            }
        );

        // A real FallbackDirs over a bare chain: no configured storefront theme, so the NFT
        // fallback is the whole chain and the registry reads exactly the one directory it
        // always did.
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('chainPaths')->willReturn([]);
        $themeDirs = new FallbackDirs($activeTheme, $registrar, $file);

        return new VariantRegistry($themeDirs, $file, $serializer, $cache, $logger, $this->createStub(ComponentRegistrarInterface::class));
    }
}
