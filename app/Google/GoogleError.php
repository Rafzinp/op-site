<?php
namespace Oslo\Google;

/** A failed call to Google. The message is safe to show to an admin: it never contains the key or a token. */
final class GoogleError extends \RuntimeException {}
