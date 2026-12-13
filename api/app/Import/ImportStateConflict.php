<?php

namespace App\Import;

use RuntimeException;

/** An import action that its current state does not allow (confirming a completed import, ...). */
final class ImportStateConflict extends RuntimeException {}
