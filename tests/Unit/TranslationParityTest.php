<?php

it('ms.json has every key in en.json', function () {
    $en = json_decode(file_get_contents(dirname(__DIR__, 2).'/lang/en.json'), true, flags: JSON_THROW_ON_ERROR);
    $ms = json_decode(file_get_contents(dirname(__DIR__, 2).'/lang/ms.json'), true, flags: JSON_THROW_ON_ERROR);

    expect(array_diff_key($en, $ms))->toBeEmpty();
    expect(array_diff_key($ms, $en))->toBeEmpty();
});
