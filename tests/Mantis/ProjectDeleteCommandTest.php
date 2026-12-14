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
 * Tests for ProjectDeleteCommand.
 *
 * @package    Tests
 * @subpackage MantisCoreTests
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;

/**
 * The access check must use the project being deleted, not the current project.
 */
class ProjectDeleteCommandTest extends MantisCoreBase {
	/**
	 * @var int Project to delete
	 */
	private $project_id;

	/**
	 * @var int|null User created by the test
	 */
	private $user_id = null;

	/**
	 * Log in as the test user and create the project to delete.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::login();
		$this->project_id = project_create( 'ProjectDeleteCommandTest ' . rand( 1, 1000000 ), '', 10 );
	}

	/**
	 * Log in again as the test user and remove test data.
	 */
	protected function tearDown(): void {
		self::login();

		if( project_exists( $this->project_id ) ) {
			project_delete( $this->project_id );
		}
		if( $this->user_id ) {
			user_delete( $this->user_id );
		}

		parent::tearDown();
	}

	/**
	 * A threshold configured for the project being deleted applies, even
	 * if the current project allows the deletion.
	 */
	public function testThresholdOfDeletedProjectApplies() {
		config_set( 'delete_project_threshold', NOBODY, ALL_USERS, $this->project_id );

		$t_command = new \ProjectDeleteCommand( [ 'query' => [ 'id' => $this->project_id ] ] );
		try {
			$t_command->execute();
			$this->fail( 'Deletion must be denied by the threshold of the project' );
		} catch( ClientException $e ) {
			$this->assertEquals( ERROR_ACCESS_DENIED, $e->getCode() );
		}

		$this->assertTrue( project_exists( $this->project_id ) );
	}

	/**
	 * A manager of the project being deleted can delete it if the threshold
	 * of that project allows it, regardless of the current project.
	 */
	public function testAccessLevelInDeletedProjectApplies() {
		config_set( 'delete_project_threshold', MANAGER, ALL_USERS, $this->project_id );

		$t_username = 'project_delete_' . rand( 1, 1000000 );
		user_create( $t_username, 'password', $t_username . '@localhost.localdomain', REPORTER, false, true );
		$this->user_id = user_get_id_by_name( $t_username );
		project_add_user( $this->project_id, $this->user_id, MANAGER );

		$this->assertTrue( auth_attempt_script_login( $t_username, 'password' ), 'Login as project manager failed' );

		$t_command = new \ProjectDeleteCommand( [ 'query' => [ 'id' => $this->project_id ] ] );
		$t_command->execute();

		$this->assertFalse( project_exists( $this->project_id ) );
	}
}
