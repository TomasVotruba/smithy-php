<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codegen\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Client\Plugin\PluginCollection;
use Smithy\Codegen\Writer\PhpCodeWriter;

final class PhpCodeWriterTest extends TestCase
{
    public function testEmptyWriterProducesHeaderOnlyOutput(): void
    {
        $writer = new PhpCodeWriter();

        $this->assertSame(
            "<?php\n\n"
            . "/*\n"
            . " * Copyright Amazon.com, Inc. or its affiliates."
            . " All Rights Reserved.\n"
            . " * SPDX-License-Identifier: Apache-2.0\n"
            . " */\n\n"
            . "declare(strict_types=1);\n\n",
            $writer->toFileContent()
        );
    }

    public function testNamespacePrintedWhenSet(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');

        $this->assertSame(
            "<?php\n\n"
            . "/*\n"
            . " * Copyright Amazon.com, Inc. or its affiliates."
            . " All Rights Reserved.\n"
            . " * SPDX-License-Identifier: Apache-2.0\n"
            . " */\n\n"
            . "declare(strict_types=1);\n\n"
            . "namespace Aws\\Example;\n\n",
            $writer->toFileContent()
        );
    }

    public function testWriteLineAppendsIndentedLineWithTrailingNewline(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeLine('$foo = 1;');

        // No indent -> indent string is empty prefix.
        $this->assertStringContainsString("\$foo = 1;\n", $writer->getBuffer());
    }

    public function testWriteLineWithoutArgEmitsBlankLine(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeLine('a');
        $writer->writeLine();
        $writer->writeLine('b');

        // Blank line is `\n` with no indent, regardless of current indent
        // level.
        $this->assertSame("a\n\nb\n", $writer->getBuffer());
    }

    public function testWriteAppendsWithoutTrailingNewline(): void
    {
        $writer = new PhpCodeWriter();
        $writer->write('return ');
        $writer->write('null;');
        $writer->writeLine();

        $this->assertSame("return null;\n", $writer->getBuffer());
    }

    public function testWriteOnlyIndentsAtLineStart(): void
    {
        $writer = new PhpCodeWriter();
        $writer->pushIndent();
        $writer->write('return ');
        $writer->write('null;');
        $writer->writeLine();

        $this->assertSame("    return null;\n", $writer->getBuffer());
    }

    public function testOpenAndCloseBlockManageIndentation(): void
    {
        $writer = new PhpCodeWriter();
        $writer->openBlock('class Foo');
        $writer->writeLine('public int $x;');
        $writer->closeBlock();

        $this->assertSame(
            "class Foo\n    public int \$x;\n}\n",
            $writer->getBuffer()
        );
    }

    public function testCloseBlockAcceptsCustomClosingLine(): void
    {
        $writer = new PhpCodeWriter();
        $writer->openBlock('$arr = [');
        $writer->writeLine("'a',");
        $writer->closeBlock('];');

        $this->assertSame(
            "\$arr = [\n    'a',\n];\n",
            $writer->getBuffer()
        );
    }

    public function testPushAndPopIndentAdjustLevelWithoutEmittingLines(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeLine('a');
        $writer->pushIndent();
        $writer->writeLine('b');
        $writer->pushIndent();
        $writer->writeLine('c');
        $writer->popIndent();
        $writer->writeLine('d');
        $writer->popIndent();
        $writer->writeLine('e');

        $this->assertSame(
            "a\n    b\n        c\n    d\ne\n",
            $writer->getBuffer()
        );
    }

    public function testAddImportEmitsUseStatementsAlphabetically(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        // Deliberately added out of order - output must be ksort'd.
        $writer->addImport(\Smithy\Http\Client\HttpClientInterface::class);
        $writer->addImport('Aws\\Core\\Credentials\\AwsCredentials');

        $output = $writer->toFileContent();

        $this->assertStringContainsString(
            "use Aws\\Core\\Credentials\\AwsCredentials;\n"
                . "use Smithy\\Http\\Client\\HttpClientInterface;\n",
            $output
        );
    }

    public function testAddImportDedupesSameFqcn(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Foo\\Bar');
        $writer->addImport('Aws\\Foo\\Bar');
        $writer->addImport('Aws\\Foo\\Bar');

        // Only one `use Aws\Foo\Bar.` line, not three.
        $output = $writer->toFileContent();
        $this->assertSame(1, substr_count($output, 'use Aws\\Foo\\Bar;'));
    }

    public function testAddImportSkipsSameNamespaceImports(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        // Same namespace as the writer - no `use` should be emitted for this.
        $writer->addImport('Aws\\Example\\SiblingClass');
        $writer->addImport('\\Aws\\Example\\RootedSiblingClass');
        $writer->addImport('Aws\\Other\\ExternalClass');

        $output = $writer->toFileContent();

        $this->assertStringNotContainsString('SiblingClass', $output);
        $this->assertStringNotContainsString('RootedSiblingClass', $output);
        $this->assertStringContainsString(
            'use Aws\\Other\\ExternalClass;',
            $output
        );
    }

    public function testAddImportAllowsAliasedSameNamespaceImports(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Example\\Schema', 'ModeledSchema');

        $this->assertStringContainsString(
            'use Aws\\Example\\Schema as ModeledSchema;',
            $writer->toFileContent()
        );
    }

    public function testAddImportStripsLeadingBackslash(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('\\Aws\\Other\\Foo');

        $this->assertStringContainsString(
            'use Aws\\Other\\Foo;',
            $writer->toFileContent()
        );
        $this->assertStringNotContainsString(
            'use \\Aws',
            $writer->toFileContent()
        );
    }

    public function testAddImportEmitsAliasWhenAliasDiffersFromShortName(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Other\\LongClassName', 'ShortName');

        $this->assertStringContainsString(
            'use Aws\\Other\\LongClassName as ShortName;',
            $writer->toFileContent()
        );
    }

    public function testAddImportSkipsAliasWhenAliasEqualsShortName(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Other\\Foo', 'Foo');

        $output = $writer->toFileContent();

        $this->assertStringContainsString("use Aws\\Other\\Foo;", $output);
        $this->assertStringNotContainsString(' as Foo', $output);
    }

    public function testAddImportReferenceAliasesOccupiedShortNames(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Modeled\\ClientConfig');

        $reference = $writer->addImportReference(
            'Aws\\Runtime\\ClientConfig',
            'RuntimeClientConfig'
        );

        $this->assertSame('RuntimeClientConfig', $reference);
        $this->assertStringContainsString(
            'use Aws\\Runtime\\ClientConfig as RuntimeClientConfig;',
            $writer->toFileContent()
        );
    }

    public function testAddImportReferenceAliasesSameNamespaceNames(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Example\\ClientConfig');

        $reference = $writer->addImportReference(
            'Aws\\Runtime\\ClientConfig',
            'RuntimeClientConfig'
        );

        $this->assertSame('RuntimeClientConfig', $reference);
        $this->assertStringContainsString(
            'use Aws\\Runtime\\ClientConfig as RuntimeClientConfig;',
            $writer->toFileContent()
        );
        $this->assertStringNotContainsString(
            'use Aws\\Example\\ClientConfig;',
            $writer->toFileContent()
        );
    }

    public function testAddImportReferenceReusesSameNamespaceClass(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Example\\ClientConfig');

        $reference = $writer->addImportReference(
            'Aws\\Example\\ClientConfig',
            'ConfiguredClientConfig'
        );

        $this->assertSame('ClientConfig', $reference);
        $this->assertStringNotContainsString(
            'use Aws\\Example\\ClientConfig;',
            $writer->toFileContent()
        );
    }

    public function testSameNamespaceImportReferenceReservesItsShortName(): void
    {
        $writer = new PhpCodeWriter('Vendor');

        $configReference = $writer->addImportReference(
            'Vendor\\PluginCollection',
            'ConfiguredClientConfig'
        );
        $pluginReference = $writer->addImportReference(
            PluginCollection::class,
            'RuntimePluginCollection'
        );

        $this->assertSame('PluginCollection', $configReference);
        $this->assertSame('RuntimePluginCollection', $pluginReference);
        $this->assertStringContainsString(
            'use ' . PluginCollection::class . ' as '
                . 'RuntimePluginCollection;',
            $writer->toFileContent()
        );
    }

    public function testAddImportReferenceHonorsReservedNames(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');

        $reference = $writer->addImportReference(
            'Aws\\Runtime\\ExampleClient',
            'RuntimeExampleClient',
            ['ExampleClient']
        );

        $this->assertSame('RuntimeExampleClient', $reference);
        $this->assertStringContainsString(
            'use Aws\\Runtime\\ExampleClient as RuntimeExampleClient;',
            $writer->toFileContent()
        );
    }

    public function testWriteDocBlockWrapsBoundaryWithSlashStarSlashLines(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock(['first line', 'second line']);

        $this->assertSame(
            "/**\n * first line\n * second line\n */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockEscapesClosingDelimiter(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock(['Text containing */ remains documentation.']);

        $this->assertSame(
            "/**\n * Text containing * / remains documentation.\n */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockEscapesQuotesThatSpanTagSections(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            '@param ?string $password Can\'t include the "&amp;" or the "\'"'
                . ' character.',
            '@param list<string>|null $groups',
            '@param ?string $systemId The term "Oracle instance" names the SGA.'
        ]);

        $this->assertSame(
            "/**\n"
            . " * @param ?string \$password Can't include the &quot;&amp;&quot;"
            . " or the &quot;'&quot; character.\n"
            . " * @param list<string>|null \$groups\n"
            . " * @param ?string \$systemId The term &quot;Oracle"
            . " instance&quot; names the SGA.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockKeepsQuotesOfOneTagSection(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            'Summary line.',
            '',
            '@param ?string $name Written as "name" or "alias".',
            '       Use "" for no name.',
            '@param list<string>|null $groups'
        ]);

        $this->assertSame(
            "/**\n"
            . " * Summary line.\n"
            . " *\n"
            . " * @param ?string \$name Written as \"name\" or \"alias\".\n"
            . " *        Use \"\" for no name.\n"
            . " * @param list<string>|null \$groups\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockEscapesQuotesOfDescriptionAndTag(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            'Sets the "mode" of the client.',
            '',
            '@param ?string $mode One of "fast" and "safe".'
        ]);

        $this->assertSame(
            "/**\n"
            . " * Sets the &quot;mode&quot; of the client.\n"
            . " *\n"
            . " * @param ?string \$mode One of &quot;fast&quot; and"
            . " &quot;safe&quot;.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockKeepsQuotesOfTheDescription(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            'Sets the "mode" of a 5" disk.',
            'The default is "safe".',
            '@param ?string $mode The mode.'
        ]);

        $this->assertSame(
            "/**\n"
            . " * Sets the \"mode\" of a 5\" disk.\n"
            . " * The default is \"safe\".\n"
            . " * @param ?string \$mode The mode.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockReadsTagSectionsFromWrappedLines(): void
    {
        // The wrap puts `@note` at the start of the second line, where a
        // parser reads a tag. A quote is before it and a quote is after it.
        $words = str_repeat('word ', 22);
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock(['Use "' . $words . '@note more" text.']);

        $this->assertSame(
            "/**\n"
            . ' * Use &quot;' . rtrim(str_repeat('word ', 21)) . "\n"
            . " * word @note more&quot; text.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockReadsAnIndentedTagLineAsTagSection(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            '@param ?string $first Written as "a".',
            '       @see "b" for the second form.'
        ]);

        $this->assertSame(
            "/**\n"
            . " * @param ?string \$first Written as &quot;a&quot;.\n"
            . " *        @see &quot;b&quot; for the second form.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockWrapsAfterItEscapesQuotes(): void
    {
        // 115 chars before the escape, 305 chars after it.
        $long = '@param ?string $text ' . rtrim(str_repeat('"aa" ', 19));
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([$long, '@param ?string $other Is "b".']);

        $buffer = $writer->getBuffer();
        $this->assertStringNotContainsString('"', $buffer);
        $this->assertSame(40, substr_count($buffer, '&quot;'));
        foreach (explode("\n", $buffer) as $line) {
            $this->assertLessThanOrEqual(
                PhpCodeWriter::DOC_WRAP_WIDTH + 3,
                strlen($line),
                "Docblock line exceeds budget: {$line}"
            );
        }
    }

    public function testWriteDocBlockKeepsAnEscapedQuoteWholeOnHardBreak(): void
    {
        // No whitespace, and the escape of the first quote passes the width.
        $token = str_repeat('x', 114) . '"y"';
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([$token, '@param ?string $other Is "b".']);

        $this->assertSame(
            "/**\n"
            . ' * ' . str_repeat('x', 114) . "\n"
            . " * &quot;y&quot;\n"
            . " * @param ?string \$other Is &quot;b&quot;.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testWriteDocBlockEscapesClosingDelimiterAndQuotes(): void
    {
        $writer = new PhpCodeWriter();
        $writer->writeDocBlock([
            'Text "a" with */ inside.',
            '@param ?string $value Is "b".'
        ]);

        $this->assertSame(
            "/**\n"
            . " * Text &quot;a&quot; with * / inside.\n"
            . " * @param ?string \$value Is &quot;b&quot;.\n"
            . " */\n",
            $writer->getBuffer()
        );
    }

    public function testExportLiteralPreservesNestedValues(): void
    {
        $this->assertSame(
            "['text' => 'customer\\'s value', 'paths' => ['C:\\\\tmp']]",
            PhpCodeWriter::exportLiteral([
                'text' => "customer's value",
                'paths' => ['C:\\tmp']
            ])
        );
    }

    public function testWriteDocBlockSoftWrapsLongLinesAtWhitespaceBoundary(): void
    {
        $writer = new PhpCodeWriter();
        // 130-char single line - exceeds the 117-char budget and must
        // break on a whitespace boundary within the first 118 chars.
        $long = str_repeat('word ', 26); // "word " x 26 = 130 chars
        $writer->writeDocBlock([$long]);

        $buffer = $writer->getBuffer();
        // Content lines must each fit inside the 117-char budget after the ` *
        // ` prefix.
        $lines = preg_split('/\n/', trim($buffer));
        self::assertIsArray($lines);
        foreach ($lines as $line) {
            $prefixLen = str_starts_with($line, ' * ') ? 3 : 0;
            $this->assertLessThanOrEqual(
                PhpCodeWriter::DOC_WRAP_WIDTH + $prefixLen,
                strlen($line),
                "Docblock line exceeds budget: {$line}"
            );
        }
    }

    #[DataProvider('shortLinePassThroughVariants')]
    public function testWrapDocLinePassesShortLinesThrough(string $input): void
    {
        $this->assertSame([$input], PhpCodeWriter::wrapDocLine($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function shortLinePassThroughVariants(): array
    {
        return [
            'empty' => [''],
            'single short word' => ['hello'],
            'well under budget' => [
                'This line is well under the docblock width budget.'
            ],
            'exactly at boundary' => [
                str_repeat('x', PhpCodeWriter::DOC_WRAP_WIDTH)
            ]
        ];
    }

    public function testWrapDocLineBreaksOnLastWhitespaceWithinBudget(): void
    {
        // Build a line that requires exactly one break.
        // First 60 chars, then a space, then 60 more - total 121 chars, one
        // whitespace to break on.
        $left = str_repeat('a', 60);
        $right = str_repeat('b', 60);
        $input = $left . ' ' . $right;

        $result = PhpCodeWriter::wrapDocLine($input);

        // Break should land at the space, yielding two lines each within
        // budget.
        $this->assertSame([$left, $right], $result);
    }

    public function testWrapDocLineKeepsParamTypeAndNameTogether(): void
    {
        $type = 'list<\\' . str_repeat('Long', 25) . '>|null';
        $input = "@param {$type} \$members The member list.";

        $this->assertSame(
            ["@param {$type} \$members", 'The member list.'],
            PhpCodeWriter::wrapDocLine($input)
        );
    }

    public function testWrapDocLineKeepsLongParamLineWithoutDescription(): void
    {
        $input = '@param list<\\' . str_repeat('Long', 30) . '>|null $members';

        $this->assertSame([$input], PhpCodeWriter::wrapDocLine($input));
    }

    public function testWrapDocLineFallsBackToHardBreakWhenNoWhitespace(): void
    {
        // No whitespace in the whole line - the wrapper must still make
        // progress
        // rather than infinite-loop. A single mid-word break at $width is fine.
        $input = str_repeat('x', 130);
        $result = PhpCodeWriter::wrapDocLine($input, 100);

        // First segment hits the hard boundary, rest fits below.
        $this->assertCount(2, $result);
        $this->assertSame(100, strlen($result[0]));
        $this->assertSame(30, strlen($result[1]));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('hardBreakEntityVariants')]
    public function testWrapDocLineHardBreakKeepsAnEscapedQuoteWhole(
        string $input,
        int $width,
        array $expected
    ): void {
        $this->assertSame(
            $expected,
            PhpCodeWriter::wrapDocLine($input, $width)
        );
    }

    /**
     * @return array<string, array{string, int, list<string>}>
     */
    public static function hardBreakEntityVariants(): array
    {
        $x = str_repeat('x', 94);
        $y = str_repeat('y', 10);

        return [
            'over the boundary: moves whole' => [
                $x . 'xxxx&quot;' . $y,
                100,
                [$x . 'xxxx', '&quot;' . $y]
            ],
            'starts five before the boundary: moves whole' => [
                $x . 'x&quot;' . $y,
                100,
                [$x . 'x', '&quot;' . $y]
            ],
            'ends at the boundary: stays' => [
                $x . '&quot;' . $y,
                100,
                [$x . '&quot;', $y]
            ],
            'after the boundary: stays' => [
                $x . 'xxxxxxxxxx&quot;' . $y,
                100,
                [$x . 'xxxxxx', 'xxxx&quot;' . $y]
            ],
            'an ampersand alone: split as before' => [
                $x . 'xxxx&y=' . $y,
                100,
                [$x . 'xxxx&y', '=' . $y]
            ],
            'a width under the entity length: still ends' => [
                '&quot;&quot;',
                5,
                ['&quot', ';', '&quot', ';']
            ]
        ];
    }

    public function testResetClearsBufferImportsAndIndentation(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Other\\Foo');
        $writer->pushIndent();
        $writer->writeLine('$x = 1;');

        $writer->reset();

        // Namespace is not reset (it's the constructor arg), but
        // body/imports/indent are.
        $output = $writer->toFileContent();
        $this->assertStringNotContainsString('use Aws\\Other\\Foo', $output);
        $this->assertStringNotContainsString('$x = 1;', $output);
        // Indent-back-to-zero: a fresh writeLine emits with no leading
        // whitespace.
        $writer->writeLine('$y = 2;');
        $this->assertStringContainsString("\$y = 2;\n", $writer->getBuffer());
        $this->assertStringNotContainsString("    \$y", $writer->getBuffer());
    }

    public function testToFileContentComposesHeaderNamespaceImportsAndBody(): void
    {
        $writer = new PhpCodeWriter('Aws\\Example');
        $writer->addImport('Aws\\Other\\Foo');
        $writer->openBlock('final class Example');
        $writer->writeLine('public int $count = 0;');
        $writer->closeBlock();

        $expected = "<?php\n\n"
            . "/*\n"
            . " * Copyright Amazon.com, Inc. or its affiliates."
            . " All Rights Reserved.\n"
            . " * SPDX-License-Identifier: Apache-2.0\n"
            . " */\n\n"
            . "declare(strict_types=1);\n\n"
            . "namespace Aws\\Example;\n\n"
            . "use Aws\\Other\\Foo;\n\n"
            . "final class Example\n"
            . "    public int \$count = 0;\n"
            . "}\n";

        $this->assertSame($expected, $writer->toFileContent());
    }

    public function testFluentApiReturnsSelf(): void
    {
        // Every mutator returns `$this` - verify chaining works and preserves
        // state.
        $writer = new PhpCodeWriter();
        $result = $writer
            ->writeLine('a')
            ->pushIndent()
            ->write('b')
            ->writeLine()
            ->popIndent()
            ->openBlock('c')
            ->closeBlock();

        $this->assertSame($writer, $result);
    }
}
