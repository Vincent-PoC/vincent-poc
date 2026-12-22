<?php

namespace App\Import;

use RuntimeException;

/** Another import action holds the import lock. */
final class ImportBusy extends RuntimeException {}
