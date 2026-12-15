<?php

namespace RisoBuddy\Connector;

use RuntimeException;

/**
 * An adapter answer that breaks the contract. Its message names the fields, and is sent to
 * RisoBuddy with `internal_error` so the problem is visible in the dashboard's connection test.
 */
class AdapterMistake extends RuntimeException
{
}
