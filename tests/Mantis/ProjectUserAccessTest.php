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
 * Tests for project specific user access levels.
 *
 * @package    Tests
 * @subpackage MantisCoreTests
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

require_once dirname( __DIR__, 2 ) . '/api/soap/mc_project_api.php';

/**
 * Changes to project specific access levels must apply immediately, even if
 * the user's access levels have been cached before.
 */
class ProjectUserAccessTest extends MantisCoreBase {
	/**
	 * @var int Private project the user is not a member of
	 */
	private $project_id;

	/**
	 * @var int[] Projects to delete after the test
	 */
	private $projects_to_delete = [];

	/**
	 * @var string Name of the user created by the test
	 */
	private $username;

	/**
	 * @var int User created by the test
	 */
	private $user_id;

	/**
	 * Create a private project and a manager without access to it.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::login();

		$this->project_id = project_create( 'ProjectUserAccessTest ' . uniqid(), '', 10, VS_PRIVATE );
		$this->projects_to_delete[] = $this->project_id;

		$this->username = 'project_user_' . uniqid();
		user_create( $this->username, 'password', $this->username . '@localhost.localdomain', MANAGER, false, true );
		$this->user_id = user_get_id_by_name( $this->username );

		# Prime the cache
		$this->assertFalse( access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * Log in again as the test user and remove test data.
	 */
	protected function tearDown(): void {
		self::login();
		config_delete( 'create_project_threshold' );

		foreach( $this->projects_to_delete as $t_project_id ) {
			project_delete( $t_project_id );
		}
		user_delete( $this->user_id );

		parent::tearDown();
	}

	/**
	 * A user who is not an administrator can create a private project and
	 * gets the project's data in return.
	 */
	public function testCreatePrivateProjectReturnsProject() {
		config_set( 'create_project_threshold', MANAGER );
		$this->assertTrue( auth_attempt_script_login( $this->username, 'password' ) );

		$t_name = 'ProjectUserAccessTest ' . uniqid();
		$t_command = new \ProjectAddCommand( [
			'payload' => [ 'name' => $t_name, 'view_state' => [ 'name' => 'private' ] ],
			'options' => [ 'return_project' => true ],
		] );
		try {
			$t_result = $t_command->execute();
		} finally {
			$t_project_id = project_get_id_by_name( $t_name );
			if( $t_project_id ) {
				$this->projects_to_delete[] = $t_project_id;
			}
		}

		$this->assertEquals( $t_name, $t_result['project']['name'] );
	}

	/**
	 * Adding a user and changing their access level apply immediately.
	 */
	public function testAddAndUpdateUser() {
		project_add_user( $this->project_id, $this->user_id, DEVELOPER );
		$this->assertEquals( DEVELOPER, access_get_local_level( $this->user_id, $this->project_id ) );

		project_add_user( $this->project_id, $this->user_id, REPORTER );
		$this->assertEquals( REPORTER, access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * Removing a user applies immediately.
	 */
	public function testRemoveUser() {
		$this->addUserAndPrimeCache();

		project_remove_user( $this->project_id, $this->user_id );

		$this->assertFalse( access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * A removed user must not keep the project as their default project.
	 */
	public function testRemoveUserResetsDefaultProject() {
		$this->addUserAndPrimeCache();
		user_pref_set_pref( $this->user_id, 'default_project', $this->project_id );
		$this->assertEquals( $this->project_id, $this->getDefaultProjectFromDatabase() );

		project_remove_user( $this->project_id, $this->user_id );

		$this->assertEquals( ALL_PROJECTS, $this->getDefaultProjectFromDatabase() );
	}

	/**
	 * Removing all users from a project applies immediately.
	 */
	public function testRemoveAllUsers() {
		$this->addUserAndPrimeCache();

		project_remove_all_users( $this->project_id );

		$this->assertFalse( access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * Deleting a user's project specific access levels applies immediately.
	 */
	public function testDeleteProjectSpecificAccessLevels() {
		$this->addUserAndPrimeCache();

		user_delete_project_specific_access_levels( $this->user_id );

		$this->assertFalse( access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * Add the user to the project and make sure this is cached.
	 */
	private function addUserAndPrimeCache(): void {
		project_add_user( $this->project_id, $this->user_id, DEVELOPER );

		access_clear_cache();
		$this->assertEquals( DEVELOPER, access_get_local_level( $this->user_id, $this->project_id ) );
	}

	/**
	 * Read the user's default project, bypassing the preferences cache.
	 */
	private function getDefaultProjectFromDatabase(): int {
		$t_query = new \DbQuery( 'SELECT default_project FROM {user_pref} WHERE user_id = :user_id AND project_id = :project_id' );
		$t_query->bind( [ 'user_id' => $this->user_id, 'project_id' => ALL_PROJECTS ] );
		$t_query->execute();

		return (int)$t_query->value();
	}
}
