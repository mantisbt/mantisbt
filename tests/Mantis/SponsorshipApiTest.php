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
 * PHPUnit tests for sponsorship API return types.
 */
class SponsorshipApiTest extends MantisCoreBase {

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
	 * Re-establish the database connection.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		self::dbConnect();
	}

	/**
	 * Verify that sponsorship ID lists contain integers.
	 *
	 * @return void
	 */
	public function testSponsorshipIdsAreIntegers(): void {
		$t_bug_id = $this->createIssue();

		try {
			$t_now = db_now();
			db_param_push();
			$t_query = 'INSERT INTO {sponsorship}
				( bug_id, user_id, amount, logo, url, date_submitted, last_updated )
				VALUES ( ' . db_param() . ', ' . db_param() . ', ' . db_param() . ', '
				. db_param() . ', ' . db_param() . ', ' . db_param() . ', ' . db_param() . ' )';
			db_query( $t_query, array(
				$t_bug_id,
				auth_get_current_user_id(),
				1,
				'',
				'',
				$t_now,
				$t_now,
			) );
			$t_sponsorship_id = db_insert_id( db_get_table( 'sponsorship' ) );

			$this->assertIsInt( $t_sponsorship_id );
			$t_sponsorship_ids = sponsorship_get_all_ids( $t_bug_id );
			$this->assertSame( [ $t_sponsorship_id ], $t_sponsorship_ids );
			$this->assertIsInt( $t_sponsorship_ids[0] );
		} finally {
			bug_delete( $t_bug_id );
		}
	}

	/**
	 * Create an issue for a sponsorship test.
	 *
	 * @return int Issue ID.
	 */
	private function createIssue() {
		$t_bug = new \BugData();
		$t_bug->project_id = 1;
		$t_bug->reporter_id = auth_get_current_user_id();
		$t_bug->summary = __CLASS__ . ': ' . uniqid( '', true );
		$t_bug->description = 'Sponsorship ID type test.';
		$t_bug->category_id = 1;

		return $t_bug->create();
	}
}
