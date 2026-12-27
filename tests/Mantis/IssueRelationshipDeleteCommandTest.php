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
 * Tests for IssueRelationshipDeleteCommand.
 *
 * @package Tests
 * @subpackage MantisCoreTests
 * @copyright Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;

/**
 * The command must use the issue's project while validating, and restore
 * the caller's project override afterwards.
 */
class IssueRelationshipDeleteCommandTest extends MantisCoreBase {
	/**
	 * Project of the test issues.
	 */
	const PROJECT_ID = 1;

	/**
	 * @var int[] Issues created by the test
	 */
	private $issue_ids = [];

	/**
	 * @var int|null Project override before the test
	 */
	private $saved_project_override;

	/**
	 * Log in and create two related issues.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::login();
		$this->saved_project_override = project_override( null );

		for( $i = 0; $i < 2; $i++ ) {
			$t_issue = new \BugData();
			$t_issue->project_id = self::PROJECT_ID;
			$t_issue->summary = __CLASS__ . ': issue ' . rand( 1, 1000000 );
			$t_issue->description = 'Test issue for relationship delete';
			$t_issue->category_id = 1;
			$this->issue_ids[] = $t_issue->create();
		}
	}

	/**
	 * Remove test data and restore the project override.
	 */
	protected function tearDown(): void {
		project_override( $this->saved_project_override );
		foreach( $this->issue_ids as $t_issue_id ) {
			bug_delete( $t_issue_id );
		}

		parent::tearDown();
	}

	/**
	 * Deleting a relationship restores the project override.
	 */
	public function testDeleteRestoresProjectOverride() {
		$t_relationship_id = relationship_add( $this->issue_ids[0], $this->issue_ids[1], BUG_RELATED );

		$t_command = new \IssueRelationshipDeleteCommand( [
			'query' => [ 'issue_id' => $this->issue_ids[0], 'relationship_id' => $t_relationship_id ],
		] );
		$t_command->execute();

		$this->assertEmpty( relationship_exists( $this->issue_ids[0], $this->issue_ids[1] ) );
		$this->assertNull( project_override_get() );
	}

	/**
	 * The update threshold of the issue's project applies, even if the
	 * current project allows the update.
	 */
	public function testThresholdOfIssueProjectApplies() {
		$t_relationship_id = relationship_add( $this->issue_ids[0], $this->issue_ids[1], BUG_RELATED );
		config_set( 'update_bug_threshold', NOBODY, ALL_USERS, self::PROJECT_ID );

		try {
			$t_command = new \IssueRelationshipDeleteCommand( [
				'query' => [ 'issue_id' => $this->issue_ids[0], 'relationship_id' => $t_relationship_id ],
			] );
			try {
				$t_command->execute();
				$this->fail( 'Deletion must be denied by the threshold of the issue project' );
			} catch( ClientException $e ) {
				$this->assertEquals( ERROR_ACCESS_DENIED, $e->getCode() );
			}
			$this->assertNull( project_override_get() );
		} finally {
			config_delete( 'update_bug_threshold', ALL_USERS, self::PROJECT_ID );
		}
	}
}
