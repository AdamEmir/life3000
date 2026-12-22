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
