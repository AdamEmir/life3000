<?php

use App\Modules\Llm\Data\PlainText;

it('cleans markdown and cuts long text', function () {
    $long = PlainText::line(str_repeat('word ', 100), 50);

    expect(PlainText::line('  **Great**   week!  ', 120))->toBe('Great week!')
        ->and(PlainText::line('## Title', 50))->toBe('Title')
        ->and(PlainText::line('Use `eggs` and __tofu__', 50))->toBe('Use eggs and tofu')
        ->and(PlainText::line("Two\nlines", 50))->toBe('Two lines')
        ->and(PlainText::line(123, 10))->toBeNull()
        ->and(PlainText::line('   ', 10))->toBeNull()
        ->and(PlainText::line('**', 10))->toBeNull()
        ->and($long)->toEndWith('…')
        ->and(mb_strlen((string) $long))->toBeLessThanOrEqual(50)
        ->and($long)->toEndWith('word…')
        ->and(PlainText::line('<b>hi</b>', 20))->toBe('<b>hi</b>');
});

it('cuts at the limit when no space is near the end', function () {
    $cut = PlainText::line(str_repeat('a', 100), 50);

    expect($cut)->toBe(str_repeat('a', 49).'…')
        ->and(PlainText::line(str_repeat('a', 50), 50))->toBe(str_repeat('a', 50));
});

it('keeps paragraphs and bullets in a block', function () {
    $long = PlainText::block(str_repeat('a', 5000), 4000);

    expect(PlainText::block("Intro\r\n\r\n\r\n* one\n• two\n- three", 4000))->toBe("Intro\n\n- one\n- two\n- three")
        ->and(PlainText::block("## Heading\n\n**Bold**   text  \n·   dot", 4000))->toBe("Heading\n\nBold text\n- dot")
        ->and(PlainText::block(['x'], 4000))->toBeNull()
        ->and(PlainText::block(" \n\n ", 4000))->toBeNull()
        ->and(mb_strlen((string) $long))->toBeLessThanOrEqual(4000)
        ->and($long)->toEndWith('…');
});

it('strips control and invisible characters', function () {
    expect(PlainText::line("a\u{200B}b\x07c\x00d\u{00A0}e", 100))->toBe('abcd e')
        ->and(PlainText::line("Tab\there", 100))->toBe('Tab here')
        ->and(PlainText::line("\u{FEFF}Start\u{2060}ed", 100))->toBe('Started')
        ->and(PlainText::line("Safe \u{202E}txet\u{202C} \u{2066}iso\u{2069}", 100))->toBe('Safe txet iso')
        ->and(PlainText::line("Line\r\nbreak", 100))->toBe('Line break')
        ->and(PlainText::line("\x00\x07", 100))->toBeNull()
        ->and(PlainText::line("Family \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", 100))->toBe("Family \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}")
        ->and(PlainText::block("One\x00\n\x1B\n\u{200B}\n\nTwo\u{00A0}\u{00A0}x", 100))->toBe("One\n\nTwo x");
});

it('never cuts inside an emoji', function () {
    $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";
    $cut = PlainText::line(str_repeat('a', 45).$family.str_repeat('b', 20), 50);

    expect($cut)->toBe(str_repeat('a', 45).'…')
        ->and(mb_strlen((string) $cut))->toBeLessThanOrEqual(50)
        ->and($cut)->not->toContain("\u{200D}");
})->skip(! function_exists('grapheme_extract'), 'needs the intl extension');
