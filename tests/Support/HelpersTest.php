<?php

declare(strict_types=1);

use Dwarf\MeiliTools\Exceptions\MeiliToolsException;
use Dwarf\MeiliTools\Helpers;
use Dwarf\MeiliTools\Tests\Models\MeiliMovie;
use Dwarf\MeiliTools\Tests\Models\Movie;
use Meilisearch\Client;

/**
 * Test Helpers::guessModelNamespace() method.
 */
test('guess model namespace', function (): void {
    expect(Helpers::guessModelNamespace(Movie::class))->toBe(Movie::class)
        ->and(Helpers::guessModelNamespace('Movie'))->toBe(Movie::class)
        ->and(Helpers::guessModelNamespace('Fake'))->toBe('Fake')
    ;
});

/**
 * Test Helpers::scoutIndexSettings() method.
 */
test('scout index settings', function (): void {
    expect(Helpers::scoutIndexSettings())->toBeEmpty();

    config(['scout.meilisearch.index-settings' => [
        Movie::class => ['sortableAttributes' => ['rating']],
        MeiliMovie::class,
        'books'           => ['filterableAttributes' => ['author']],
        'testing-authors' => [],
    ]]);

    expect(Helpers::scoutIndexSettings())->toBe([
        Movie::class      => ['sortableAttributes' => ['rating']],
        MeiliMovie::class => [],
        'books'           => ['filterableAttributes' => ['author']],
        'testing-authors' => [],
    ])
        ->and(Helpers::scoutModels())->toBe([Movie::class, MeiliMovie::class])
        ->and(Helpers::scoutIndexes())->toBe([
            'testing-books'   => ['filterableAttributes' => ['author']],
            'testing-authors' => [],
        ])
    ;
});

/**
 * Test Helpers::scoutIndexName() method.
 */
test('scout index name', function (): void {
    expect(Helpers::scoutIndexName('books'))->toBe('testing-books')
        ->and(Helpers::scoutIndexName('testing-books'))->toBe('testing-books')
    ;

    config(['scout.prefix' => '']);
    expect(Helpers::scoutIndexName('books'))->toBe('books');
});

/**
 * Test Helpers::isSearchableModel() method.
 */
test('is searchable model', function (string $class, bool $expected): void {
    expect(Helpers::isSearchableModel($class))->toBe($expected);
})->with([
    'movie'       => [Movie::class, true],
    'meili movie' => [MeiliMovie::class, true],
    'not a model' => [Helpers::class, false],
    'fake'        => ['Fake', false],
]);

/**
 * Test Helpers::sortSettings() method.
 */
test('sort settings', function (): void {
    $sorted = Helpers::sortSettings([
        'typoTolerance' => [
            'disableOnNumbers'    => true,
            'disableOnWords'      => ['b', 'a'],
            'minWordSizeForTypos' => ['twoTypos' => 9, 'oneTypo' => 5],
        ],
        'synonyms'             => ['b' => ['y', 'x'], 'a' => ['z']],
        'stopWords'            => ['b', '10', 'a', '9', 'a'],
        'searchableAttributes' => ['b', 'a', 'b'],
        'filterableAttributes' => ['b', 'a', 'b'],
        'faceting'             => ['sortFacetValuesBy' => ['b' => 'count'], 'maxValuesPerFacet' => 10],
        'localizedAttributes'  => [['locales' => ['jpn'], 'attributePatterns' => ['b', 'a']]],
    ]);

    expect($sorted)->toBe([
        'faceting'             => ['maxValuesPerFacet' => 10, 'sortFacetValuesBy' => ['*' => 'alpha', 'b' => 'count']],
        'filterableAttributes' => ['b', 'a', 'b'],
        'localizedAttributes'  => [['attributePatterns' => ['b', 'a'], 'locales' => ['jpn']]],
        'searchableAttributes' => ['b', 'a'],
        'stopWords'            => ['10', '9', 'a', 'b'],
        'synonyms'             => ['a' => ['z'], 'b' => ['y', 'x']],
        'typoTolerance'        => [
            'minWordSizeForTypos' => ['oneTypo' => 5, 'twoTypos' => 9],
            'disableOnWords'      => ['a', 'b'],
            'disableOnNumbers'    => true,
        ],
    ]);
});

/**
 * Test Helpers::sortSettings() method with stop words, which are normalized like MeiliSearch does.
 */
test('sort settings with stop words', function (array $stopWords, array $expected): void {
    expect(Helpers::sortSettings(['stopWords' => $stopWords]))->toBe(['stopWords' => $expected]);
})->with([
    'ascii'         => [['the', 'The', 'a'], ['The', 'a', 'the']],
    'accents'       => [['für', 'año', 'été'], ["an\u{303}o", "e\u{301}te\u{301}", "fu\u{308}r"]],
    'nordic'        => [['på', 'können', 'Ärger', 'Öl', "A\u{30A}r", "\u{212B}"], ['können', 'på', 'Ärger', 'Å', 'År', 'Öl']],
    'compatibility' => [['ﬁ', '²', 'ＡＢＣ'], ['2', 'ABC', 'fi']],
    'combining'     => [["\u{1E9B}\u{323}"], ["s\u{307}\u{323}"]],
    'duplicates'    => [['für', "fu\u{308}r", 'für'], ["fu\u{308}r"]],
    'zero'          => [['0', '⁰', '₀', '⓪', '０'], ['0']],
    'control'       => [["a\u{0}b\u{7F}\u{9F}", "a\tb", "a\u{85}b"], ["a\tb", 'ab', "a\u{85}b"]],
    'arabic'        => [
        ["\u{641}\u{64A}", "\u{639}\u{644}\u{649}", "\u{643}\u{627}\u{646}", "\u{626}"],
        ["\u{639}\u{644}\u{6CC}", "\u{641}\u{6CC}", "\u{6A9}\u{627}\u{646}", "\u{6CC}\u{654}"],
    ],
    'persian'       => [["\u{645}\u{6CC}\u{200C}\u{634}\u{648}\u{62F}"], ["\u{645}\u{6CC}\u{634}\u{648}\u{62F}"]],
    'persian signs' => [["\u{6F0}\u{6F1}\u{6F9}", "\u{60C}", "\u{61F}"], [',', '019', '?']],
]);

/**
 * Test Helpers::modelIndexName() method.
 */
test('model index name', function (): void {
    expect(Helpers::modelIndexName(Movie::class))->toBe('testing-movies')
        ->and(fn () => Helpers::modelIndexName(Helpers::class))
        ->toThrow(MeiliToolsException::class, "Class 'Dwarf\\MeiliTools\\Helpers' is not a searchable model")
    ;
});

/**
 * Test Helpers::engineVersion() method.
 */
test('engine version', function (): void {
    expect(Helpers::engineVersion())->toMatch('/^\d+\.\d+\.\d+/');

    config(['scout.meilisearch.host' => 'http://localhost:7777']);
    app()->forgetInstance(Client::class);

    expect(Helpers::engineVersion())->toBeNull();
});

/**
 * Test Helpers::formatBytes() method.
 */
test('format bytes', function (float|int $bytes, string $expected): void {
    expect(Helpers::formatBytes($bytes))->toBe($expected);
})->with([
    'zero'      => [0, '0 B'],
    'bytes'     => [512, '512 B'],
    'kilobytes' => [1536, '1.5 KB'],
    'megabytes' => [57196544, '54.5 MB'],
    'terabytes' => [1024 ** 4 * 2, '2 TB'],
]);
