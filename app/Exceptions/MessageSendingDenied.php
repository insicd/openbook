<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/** Preserve field-level feedback in the web composer while identifying a policy denial. */
final class MessageSendingDenied extends ValidationException {}
