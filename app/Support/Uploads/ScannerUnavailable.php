<?php

namespace App\Support\Uploads;

use RuntimeException;

/** The scan could not be done (socket down, timeout, clamd error); it says nothing about the file. */
final class ScannerUnavailable extends RuntimeException {}
