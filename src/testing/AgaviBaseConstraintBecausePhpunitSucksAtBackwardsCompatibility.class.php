<?php

// +---------------------------------------------------------------------------+
// | This file is part of the Agavi package.                                   |
// | Copyright (c) 2005-2011 the Agavi Project.                                |
// |                                                                           |
// | For the full copyright and license information, please view the LICENSE   |
// | file that was distributed with this source code. You can also view the    |
// | LICENSE file online at http://www.agavi.org/LICENSE.txt                   |
// |   vi: set noexpandtab:                                                    |
// |   Local Variables:                                                        |
// |   indent-tabs-mode: t                                                     |
// |   End:                                                                    |
// +---------------------------------------------------------------------------+

use PHPUnit\Framework\Constraint\Constraint;

/**
 * Base constraint for all Agavi constraints.
 *
 * Historically this class catered for the breaking changes between PHPUnit
 * 3.5 and 3.6. Since PHPUnit 10 the constraint API is stable, so all that is
 * left is a common base class for Agavi's own constraints.
 *
 * @package    agavi
 * @subpackage testing
 *
 * @author     David Zülke <david.zuelke@bitextender.com>
 * @copyright  The Agavi Project
 *
 * @since      1.0.7
 *
 * @version    $Id$
 */
abstract class AgaviBaseConstraintBecausePhpunitSucksAtBackwardsCompatibility extends Constraint
{
}
