<?php
declare(strict_types=1);

namespace Municipios;

/** The catalog is valid, but its combined population does not fit a PHP integer. */
final class PopulationTotalOverflow extends \InvalidArgumentException
{
}
