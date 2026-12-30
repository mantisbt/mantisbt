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

namespace Mantis\tests\Mantis;

/**
 * PHPUnit tests for category API return types.
 */
class CategoryApiTest extends MantisCoreBase {

	/**
	 * Initialize the test class and authenticate the test user.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::login();
	}

	/**
	 * Verify that category APIs return integer IDs and preserve the miss value.
	 *
	 * @return void
	 */
	public function testCategoryGetIdByNameReturnsInteger(): void {
		self::dbConnect();
		$t_category_name = 'CategoryApiTest-' . uniqid( '', true );
		$t_category_id = category_add( 1, $t_category_name );

		try {
			$this->assertIsInt( $t_category_id );
			$this->assertSame( $t_category_id, category_get_id_by_name( $t_category_name, 1 ) );
			$this->assertFalse(
				category_get_id_by_name( 'Missing-' . uniqid( '', true ), 1, false )
			);
		} finally {
			category_remove( $t_category_id );
		}
	}
}
