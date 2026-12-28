<?php

use Hop\Ui\Locales;

/*
| A form with a file over post_max_size: PHP throws the whole body away and the request is refused before the web
| middleware runs. The person still gets a page in their language that says what to do.
*/

it('answers a form that is too large with a page in the language of the visitor', function (string $lang) {
    $catalog = json_decode((string) file_get_contents(lang_path("{$lang}.json")), true);
    $html = $this->withoutVite()->withUnencryptedCookie('hop_lang', $lang)
        ->call('POST', '/some-form', [], ['hop_lang' => $lang], [], ['CONTENT_LENGTH' => 99_999_999, 'HTTP_COOKIE' => 'hop_lang='.$lang])
        ->assertStatus(413)->getContent();

    expect($html)->toContain('<html lang="'.$lang.'"')
        ->toContain(e($catalog['This file is too large']))
        ->toContain(e($catalog['Nothing was sent. Go back and choose a smaller file.']));
})->with(fn () => Locales::codes());
