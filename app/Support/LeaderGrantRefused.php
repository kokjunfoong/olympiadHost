<?php

namespace App\Support;

/** A leader grant that would break the voting rule (global, or a second delegation); the message is safe to show. */
final class LeaderGrantRefused extends \DomainException {}
