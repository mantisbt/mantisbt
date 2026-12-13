<?php
# MantisBT - A PHP based bugtracking system

# MantisBT is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 2 of the License, or
# (at your option) any later version.
#
# MantisBT is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with MantisBT.  If not, see <http://www.gnu.org/licenses/>.

/**
 * MantisBT Core Unit Tests
 *
 * @package    Tests
 * @subpackage Helper
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       https://www.mantisbt.org
 */

declare(strict_types=1);

namespace Mantis\tests\Mantis\Helper;

use Mantis\Exceptions\ClientException;
use Mantis\tests\Mantis\MantisCoreBase;

/**
 * Tests for parsing project ids (Helper API).
 *
 * @see helper_parse_project_id()
 * @see helper_parse_project_id_or_all()
 */
final class ParseProjectIdTest extends MantisCoreBase {

	/**
	 * Valid project ids are returned as integers.
	 *
	 * @param string $p_function   The helper function to call.
	 * @param mixed  $p_project_id The id to parse.
	 * @param int    $p_expected   The expected project id.
	 * @return void
	 *
	 * @dataProvider providerValid
	 */
	public function testValid( string $p_function, $p_project_id, int $p_expected ): void {
		$this->assertSame( $p_expected, $p_function( $p_project_id ) );
	}

	/**
	 * Data provider for testValid
	 *
	 * @return array
	 */
	public static function providerValid(): array {
		return [
			'int' => [ 'helper_parse_project_id', 5, 5 ],
			'numeric string' => [ 'helper_parse_project_id', '5', 5 ],
			'or_all: specific project' => [ 'helper_parse_project_id_or_all', 7, 7 ],
			'or_all: all projects int' => [ 'helper_parse_project_id_or_all', ALL_PROJECTS, ALL_PROJECTS ],
			'or_all: all projects string' => [ 'helper_parse_project_id_or_all', '0', ALL_PROJECTS ],
		];
	}

	/**
	 * Missing, non-numeric and out of range ids are rejected.
	 *
	 * @param string $p_function      The helper function to call.
	 * @param mixed  $p_project_id    The id to parse.
	 * @param int    $p_expected_code The expected error code.
	 * @return void
	 *
	 * @dataProvider providerInvalid
	 */
	public function testInvalid( string $p_function, $p_project_id, int $p_expected_code ): void {
		try {
			$p_function( $p_project_id );
			$this->fail( 'Expected exception was not thrown' );
		} catch( ClientException $e ) {
			$this->assertSame( $p_expected_code, $e->getCode() );
		}
	}

	/**
	 * Data provider for testInvalid
	 *
	 * @return array
	 */
	public static function providerInvalid(): array {
		return [
			'null' => [ 'helper_parse_project_id', null, ERROR_GPC_VAR_NOT_FOUND ],
			'all projects' => [ 'helper_parse_project_id', ALL_PROJECTS, ERROR_INVALID_FIELD_VALUE ],
			'negative' => [ 'helper_parse_project_id', -1, ERROR_INVALID_FIELD_VALUE ],
			'non-numeric' => [ 'helper_parse_project_id', 'abc', ERROR_INVALID_FIELD_VALUE ],
			'or_all: null' => [ 'helper_parse_project_id_or_all', null, ERROR_GPC_VAR_NOT_FOUND ],
			'or_all: empty string' => [ 'helper_parse_project_id_or_all', '', ERROR_GPC_VAR_NOT_FOUND ],
			'or_all: negative' => [ 'helper_parse_project_id_or_all', -1, ERROR_INVALID_FIELD_VALUE ],
			'or_all: non-numeric' => [ 'helper_parse_project_id_or_all', 'abc', ERROR_INVALID_FIELD_VALUE ],
			'or_all: fraction of zero' => [ 'helper_parse_project_id_or_all', '0.5', ERROR_INVALID_FIELD_VALUE ],
			'or_all: float zero' => [ 'helper_parse_project_id_or_all', 0.0, ERROR_INVALID_FIELD_VALUE ],
		];
	}
}
