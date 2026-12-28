<?php

namespace App\Support;

use RuntimeException;

/** Another request took this CSV import over: the row being written is undone (see LinkImportController). */
class ImportTakenOver extends RuntimeException {}
