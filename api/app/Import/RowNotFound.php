<?php

namespace App\Import;

use RuntimeException;

/** The row is not in the import: it was never read, or was left out. */
final class RowNotFound extends RuntimeException {}
