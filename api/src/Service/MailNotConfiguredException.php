<?php

namespace App\Service;

/** The server has no usable mail settings. The message only names settings, never their values. */
final class MailNotConfiguredException extends \RuntimeException
{
}
