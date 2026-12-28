<?php

// The Laravel messages under a form field. This file is the same in HEL.ink, LinkHop and BioHop: keep the three equal.
// The names of this app's own fields, and the messages written for one field, are in form-fields.php.
// English: the texts are Laravel's own, only the names and the special messages are added.
$form = require __DIR__.'/form-fields.php';

return [
    'attributes' => $form['names'],
    'custom' => $form['messages'],
];
