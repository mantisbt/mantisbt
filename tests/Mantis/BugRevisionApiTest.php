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
 * PHPUnit tests for bug revision API return types.
 */
class BugRevisionApiTest extends MantisCoreBase {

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
	 * Verify inserted and no-op revision paths return integer IDs.
	 *
	 * @return void
	 */
	public function testBugRevisionIdsAreIntegers(): void {
		$t_bug_id = $this->createIssue();

		try {
			$t_user_id = auth_get_current_user_id();
			$t_revision_id = bug_revision_add( $t_bug_id, $t_user_id, REV_DESCRIPTION, 'revision value' );
			$this->assertIsInt( $t_revision_id );

			$t_same_revision_id = bug_revision_add( $t_bug_id, $t_user_id, REV_DESCRIPTION, 'revision value' );
			$this->assertIsInt( $t_same_revision_id );
			$this->assertSame( $t_revision_id, $t_same_revision_id );
			$this->assertNull( bug_revision_add( $t_bug_id, $t_user_id, REV_ANY, 'ignored value' ) );
		} finally {
			bug_delete( $t_bug_id );
		}
	}

	/**
	 * Create an issue for a revision test.
	 *
	 * @return int Issue ID.
	 */
	private function createIssue() {
		$t_bug = new \BugData();
		$t_bug->project_id = 1;
		$t_bug->reporter_id = auth_get_current_user_id();
		$t_bug->summary = __CLASS__ . ': ' . uniqid( '', true );
		$t_bug->description = 'Bug revision ID type test.';
		$t_bug->category_id = 1;

		return $t_bug->create();
	}
}
