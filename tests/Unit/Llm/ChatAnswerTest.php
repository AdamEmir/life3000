<?php

use App\Modules\Llm\Data\ChatAnswer;

it('reads a chat answer', function () {
    expect(ChatAnswer::fromModelJson(['answer' => "Hi\n\n* a"])?->text)->toBe("Hi\n\n- a");
});

it('reads a chat answer under another key', function () {
    expect(ChatAnswer::fromModelJson(['response' => 'x'])?->text)->toBe('x')
        ->and(ChatAnswer::fromModelJson(['text' => 'z'])?->text)->toBe('z')
        ->and(ChatAnswer::fromModelJson(['content' => 'y'])?->text)->toBe('y')
        ->and(ChatAnswer::fromModelJson(['answer' => '']))->toBeNull()
        ->and(ChatAnswer::fromModelJson(['answer' => 5]))->toBeNull()
        ->and(ChatAnswer::fromModelJson([]))->toBeNull();
});
