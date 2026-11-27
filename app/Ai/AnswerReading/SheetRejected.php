<?php

namespace App\Ai\AnswerReading;

use RuntimeException;

/** The sheet or the AI reply cannot be used; the message is safe to show. */
final class SheetRejected extends RuntimeException {}
