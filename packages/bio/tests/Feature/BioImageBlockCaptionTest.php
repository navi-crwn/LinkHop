<?php

/*
 * A picture uploaded as a new image block starts without a caption. The block's title is drawn under the
 * picture on the public page, so taking the file name (IMG_2041.jpg) showed it to every visitor.
 */
test('an uploaded picture block does not take the file name as its caption', function () {
    $editor = file_get_contents(dirname(__DIR__, 2).'/resources/views/editor/index.blade.php');

    expect($editor)->not->toContain("title: file.name || '',")
        ->toContain("title: '', // the title shows as a caption under the picture: never the file name");
});
