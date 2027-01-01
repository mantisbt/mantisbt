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
 * Test cases for IssueUpdatePageCommand
 *
 * @package    Tests
 * @subpackage IssueUpdatePageCommand
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 *
 * @noinspection PhpIllegalPsrClassPathInspection
 */

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;

/**
 * PHPUnit tests for IssueUpdatePageCommand
 */
class IssueUpdatePageCommandTest extends MantisCoreBase {
	/**
	 * The fields that can be enabled on the update page, with the key of the
	 * corresponding show flag.
	 */
	private const FIELDS = array(
		'additional_info' => 'additional_information',
		'attachments' => 'attachments',
		'category_id' => 'category',
		'date_submitted' => 'created_at',
		'description' => 'description',
		'due_date' => 'due_date',
		'eta' => 'eta',
		'fixed_in_version' => 'fixed_in_version',
		'handler' => 'handler',
		'id' => 'id',
		'last_updated' => 'updated_at',
		'os' => 'os',
		'os_build' => 'os_build',
		'platform' => 'platform',
		'priority' => 'priority',
		'product_build' => 'product_build',
		'product_version' => 'version',
		'project' => 'project',
		'projection' => 'projection',
		'reporter' => 'reporter',
		'reproducibility' => 'reproducibility',
		'resolution' => 'resolution',
		'severity' => 'severity',
		'status' => 'status',
		'steps_to_reproduce' => 'steps_to_reproduce',
		'summary' => 'summary',
		'tags' => 'tags',
		'target_version' => 'target_version',
		'view_state' => 'view_state',
	);

	/**
	 * @var array Original values of the global configs changed by the test,
	 *            keyed by config name. A value of false means not set.
	 */
	private $config_backup = array();

	/**
	 * @var int[] Issues to delete.
	 */
	private $issue_ids = array();

	/**
	 * @var int[] Users to delete.
	 */
	private $user_ids = array();

	/**
	 * @var int[] Projects to delete.
	 */
	private $project_ids = array();

	/**
	 * @var int[] Custom fields to delete.
	 */
	private $custom_field_ids = array();

	/**
	 * @var int[] Tags to delete.
	 */
	private $tag_ids = array();

	/**
	 * Logs in as the administrator, with the project override cleared.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::login();
		project_override( null );
	}
	/**
	 * Removes the fixtures and restores the configuration.
	 */
	protected function tearDown(): void {
		self::login();
		project_override( null );

		foreach( $this->issue_ids as $t_id ) {
			bug_delete( $t_id );
		}
		foreach( $this->tag_ids as $t_id ) {
			tag_delete( $t_id );
		}
		foreach( $this->custom_field_ids as $t_id ) {
			custom_field_destroy( $t_id );
		}
		foreach( $this->user_ids as $t_id ) {
			user_delete( $t_id );
		}
		foreach( $this->project_ids as $t_id ) {
			project_delete( $t_id );
		}
		foreach( $this->config_backup as $t_config => $t_value ) {
			$this->restoreConfig( $t_config, $t_value );
		}

		parent::tearDown();
	}

	/**
	 * A missing, invalid or unknown issue is rejected.
	 */
	public function testRejectsInvalidIssue() {
		$this->assertRejected( array(), ERROR_GPC_VAR_NOT_FOUND );
		$this->assertRejected( array( 'issue_id' => 'abc' ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'issue_id' => 0 ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'issue_id' => 999999 ), ERROR_BUG_NOT_FOUND );
	}

	/**
	 * The user must have the update threshold of the issue's project: the
	 * boundary is the user's access level.
	 */
	public function testUpdateThresholdBoundary() {
		$t_project_id = $this->createProject();
		$t_issue_id = $this->createIssue( $t_project_id );
		$this->setTestConfig( 'update_bug_threshold', UPDATER );
		$this->loginAsUser( UPDATER );

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertSame( $t_project_id, $t_result['issue']['project']['id'] );

		config_set( 'update_bug_threshold', DEVELOPER, NO_USER, $t_project_id );
		$this->assertRejected( array( 'issue_id' => $t_issue_id ), ERROR_ACCESS_DENIED );
	}

	/**
	 * An issue that the user cannot view cannot be updated, even if the user
	 * has the update threshold.
	 */
	public function testRequiresViewAccess() {
		$t_project_id = $this->createProject();
		$t_public_id = $this->createIssue( $t_project_id );
		$t_private_id = $this->createIssue( $t_project_id, array( 'view_state' => VS_PRIVATE ) );
		$this->setTestConfig( 'private_bug_threshold', DEVELOPER );
		$this->setTestConfig( 'update_bug_threshold', UPDATER );
		$this->loginAsUser( UPDATER );

		$this->assertSame( $t_public_id, $this->executeCommand( $t_public_id )['issue']['id'] );
		$this->assertRejected( array( 'issue_id' => $t_private_id ), ERROR_ACCESS_DENIED );

		$this->setTestConfig( 'view_bug_threshold', array( REPORTER, DEVELOPER ) );
		$this->assertRejected( array( 'issue_id' => $t_public_id ), ERROR_ACCESS_DENIED );
	}

	/**
	 * A read-only issue is rejected, unless the user can update those. Users
	 * who cannot update the issue are not told that it is read-only.
	 */
	public function testRejectsReadOnlyIssue() {
		$t_issue_id = $this->createIssue( 1, array( 'status' => RESOLVED ) );
		$t_query = array( 'issue_id' => $t_issue_id );
		$this->setTestConfig( 'update_bug_threshold', UPDATER );
		$this->setTestConfig( 'update_readonly_bug_threshold', DEVELOPER );
		$this->setTestConfig( 'bug_readonly_status_threshold', RESOLVED );

		$this->loginAsUser( DEVELOPER );
		$this->assertSame( $t_issue_id, $this->executeCommand( $t_issue_id )['issue']['id'] );

		$this->loginAsUser( REPORTER );
		$this->assertRejected( $t_query, ERROR_ACCESS_DENIED );

		$this->loginAsUser( UPDATER );
		$this->assertRejected( $t_query, ERROR_BUG_READ_ONLY_ACTION_DENIED );

		$this->setTestConfig( 'bug_readonly_status_threshold', CLOSED );
		$this->assertSame( $t_issue_id, $this->executeCommand( $t_issue_id )['issue']['id'] );
	}

	/**
	 * The settings are those of the issue's project, not of the current one,
	 * and the project override is restored.
	 */
	public function testUsesProjectOfIssue() {
		$t_project_id = $this->createProject();
		$t_issue_id = $this->createIssue( $t_project_id );
		$this->setTestConfig( 'bug_update_page_fields', array( 'severity' ) );
		config_set( 'bug_update_page_fields', array( 'priority' ), NO_USER, $t_project_id );

		project_override( 1 );
		$t_result = $this->executeCommand( $t_issue_id );

		$this->assertSame( $t_project_id, $t_result['issue']['project']['id'] );
		$this->assertTrue( $t_result['show']['priority'] );
		$this->assertFalse( $t_result['show']['severity'] );
		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * Provides the fields that can be enabled for the update page, with the
	 * key of the corresponding show flag.
	 *
	 * @return array[] The field and show flag key pairs.
	 */
	public static function providerFields(): array {
		$t_data = array();
		foreach( self::FIELDS as $t_field => $t_key ) {
			$t_data[$t_field] = array( $t_field, $t_key );
		}

		return $t_data;
	}

	/**
	 * A field is shown when it is the only one enabled, and is the only one
	 * hidden when all the others are enabled.
	 *
	 * @dataProvider providerFields
	 *
	 * @param string $p_field The field enabled for the update page.
	 * @param string $p_key   The key of its show flag.
	 */
	public function testShowFollowsUpdatePageFields( string $p_field, string $p_key ) {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1 );

		$this->setTestConfig( 'bug_update_page_fields', array( $p_field ) );
		$t_show = $this->getFieldFlags( $this->executeCommand( $t_issue_id ) );
		$this->assertSame( array( $p_key ), array_keys( $t_show, true, true ) );

		$t_others = array_diff( array_keys( self::FIELDS ), array( $p_field ) );
		$this->setTestConfig( 'bug_update_page_fields', array_values( $t_others ) );
		$t_show = $this->getFieldFlags( $this->executeCommand( $t_issue_id ) );
		$this->assertSame( array( $p_key ), array_keys( $t_show, false, true ) );
	}

	/**
	 * Fields that are enabled for the update page are still hidden when the
	 * feature they depend on is disabled, and only those.
	 */
	public function testFieldHiddenWhenFeatureDisabled() {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1 );

		$t_features = array(
			'enable_eta' => array( 'eta' ),
			'enable_projection' => array( 'projection' ),
			'enable_product_build' => array( 'product_build' ),
			'enable_profiles' => array( 'os', 'os_build', 'platform' ),
			'show_product_version' => array( 'fixed_in_version', 'product_build', 'target_version', 'version' ),
		);

		foreach( $t_features as $t_config => $t_expected ) {
			$this->setTestConfig( $t_config, OFF );
			$t_show = $this->getFieldFlags( $this->executeCommand( $t_issue_id ) );
			$t_hidden = array_keys( $t_show, false, true );
			sort( $t_hidden );
			$this->assertSame( $t_expected, $t_hidden, "Hidden with '$t_config' off" );
			$this->setTestConfig( $t_config, ON );
		}
	}

	/**
	 * Fields that need an access level are shown only to users who have it,
	 * and their values and lists are returned only to them.
	 */
	public function testShowFollowsThresholds() {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1, array(
			'handler_id' => auth_get_current_user_id(),
			'due_date' => time(),
		) );
		$this->setTestConfig( 'update_bug_assign_threshold', UPDATER );
		$t_thresholds = array(
			'handler' => 'view_handler_threshold',
			'due_date' => 'due_date_view_threshold',
			'tags' => 'tag_view_threshold',
			'target_version' => 'roadmap_update_threshold',
			'note_private' => 'private_bugnote_threshold',
		);

		$this->loginAsUser( UPDATER );
		foreach( $t_thresholds as $t_field => $t_config ) {
			$this->setTestConfig( $t_config, UPDATER );
			$t_result = $this->executeCommand( $t_issue_id );
			$this->assertTrue( $t_result['show'][$t_field], "Field '$t_field' at threshold" );

			$this->setTestConfig( $t_config, DEVELOPER );
			$t_result = $this->executeCommand( $t_issue_id );
			$this->assertFalse( $t_result['show'][$t_field], "Field '$t_field' above threshold" );
			$this->setTestConfig( $t_config, UPDATER );
		}

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertArrayHasKey( 'handler', $t_result['issue'] );
		$this->assertArrayHasKey( 'handlers', $t_result['configs'] );
		$this->assertArrayHasKey( 'due_date', $t_result['issue'] );
		$this->assertArrayHasKey( 'overdue', $t_result['issue'] );
		$this->assertArrayHasKey( 'target_version', $t_result['configs'] );

		foreach( $t_thresholds as $t_config ) {
			$this->setTestConfig( $t_config, DEVELOPER );
		}
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertArrayNotHasKey( 'handler', $t_result['issue'] );
		$this->assertArrayNotHasKey( 'handlers', $t_result['configs'] );
		$this->assertArrayNotHasKey( 'due_date', $t_result['issue'] );
		$this->assertArrayNotHasKey( 'overdue', $t_result['issue'] );
		$this->assertArrayNotHasKey( 'target_version', $t_result['configs'] );
	}

	/**
	 * The permissions follow their thresholds: the boundary is the user's
	 * access level. A field that cannot be updated is still shown, but without
	 * its list.
	 */
	public function testPermissionsFollowThresholds() {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1 );
		$t_thresholds = array(
			'view_state_update' => 'change_view_status_threshold',
			'handler_update' => 'update_bug_assign_threshold',
			'due_date_update' => 'due_date_update_threshold',
			'note_set_view_state' => 'set_view_status_threshold',
			'time_tracking_edit' => 'time_tracking_edit_threshold',
			'attachment_add' => 'upload_bug_file_threshold',
			'tag_attach' => 'tag_attach_threshold',
			'tag_create' => 'tag_create_threshold',
			'tag_detach:*' => 'tag_detach_threshold',
			'tag_detach:own' => 'tag_detach_own_threshold',
		);
		foreach( $t_thresholds as $t_config ) {
			$this->setTestConfig( $t_config, UPDATER );
		}

		$this->loginAsUser( UPDATER );
		$t_at_threshold = $this->executeCommand( $t_issue_id );
		foreach( $t_thresholds as $t_permission => $t_config ) {
			$this->assertTrue( $t_at_threshold['permissions'][$t_permission], "'$t_permission' at threshold" );

			$this->setTestConfig( $t_config, DEVELOPER );
			$t_result = $this->executeCommand( $t_issue_id );
			$this->assertSame(
				array( $t_permission => false ) + $t_at_threshold['permissions'],
				array( $t_permission => $t_result['permissions'][$t_permission] ) + $t_result['permissions'],
				"Only '$t_permission' is lost above threshold" );
			$this->assertSame( $t_at_threshold['show'], $t_result['show'] );
			$this->setTestConfig( $t_config, UPDATER );
		}
		$this->assertSame( prepare_enum_list( 'view_state' ), $t_at_threshold['configs']['view_state'] );
		$this->assertArrayHasKey( 'handlers', $t_at_threshold['configs'] );

		$this->setTestConfig( 'change_view_status_threshold', DEVELOPER );
		$this->setTestConfig( 'update_bug_assign_threshold', DEVELOPER );
		$t_configs = $this->executeCommand( $t_issue_id )['configs'];
		$this->assertArrayNotHasKey( 'view_state', $t_configs );
		$this->assertArrayNotHasKey( 'handlers', $t_configs );
	}

	/**
	 * Without the access level to add notes, nothing about the note is shown.
	 */
	public function testNote() {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1 );
		$this->setTestConfig( 'set_view_status_threshold', UPDATER );
		$this->setTestConfig( 'add_bugnote_threshold', UPDATER );
		$this->setTestConfig( 'time_tracking_edit_threshold', UPDATER );
		$this->setTestConfig( 'default_bugnote_view_status', VS_PRIVATE );
		$this->loginAsUser( UPDATER );

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertTrue( $t_result['permissions']['note_add'] );
		$this->assertTrue( $t_result['permissions']['time_tracking_edit'] );
		$this->assertTrue( $t_result['configs']['note_private'] );

		$this->setTestConfig( 'default_bugnote_view_status', VS_PUBLIC );
		$this->assertFalse( $this->executeCommand( $t_issue_id )['configs']['note_private'] );

		$this->setTestConfig( 'time_tracking_enabled', OFF );
		$this->assertFalse( $this->executeCommand( $t_issue_id )['permissions']['time_tracking_edit'] );
		$this->setTestConfig( 'time_tracking_enabled', ON );

		$this->setTestConfig( 'add_bugnote_threshold', DEVELOPER );
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertFalse( $t_result['permissions']['note_add'] );
		$this->assertFalse( $t_result['permissions']['note_set_view_state'] );
		$this->assertFalse( $t_result['permissions']['time_tracking_edit'] );
		$this->assertFalse( $t_result['show']['note_private'] );
		$this->assertArrayNotHasKey( 'note_private', $t_result['configs'] );
	}

	/**
	 * The reporter can be changed to the users who can report, whose list is
	 * returned only on request, but not by users who can only view their own
	 * issues.
	 */
	public function testReporter() {
		$this->setTestConfig( 'bug_update_page_fields', array( 'reporter' ) );
		$this->setTestConfig( 'report_bug_threshold', UPDATER );
		$t_reporter_id = $this->createUser( REPORTER );
		$t_other_reporter_id = $this->createUser( REPORTER );
		$t_user_id = $this->loginAsUser( UPDATER );
		$t_issue_id = $this->createIssue( 1, array( 'reporter_id' => $t_reporter_id, 'handler_id' => $t_user_id ) );

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertTrue( $t_result['permissions']['reporter_update'] );
		$this->assertSame( $t_reporter_id, $t_result['issue']['reporter']['id'] );
		$this->assertArrayNotHasKey( 'reporters', $t_result['configs'] );

		$t_result = $this->executeCommand( $t_issue_id, array( 'reporter_edit' => true ) );
		$t_ids = array_column( $t_result['configs']['reporters'], 'id' );
		$this->assertContains( $t_user_id, $t_ids );
		$this->assertContains( $t_reporter_id, $t_ids );
		$this->assertNotContains( $t_other_reporter_id, $t_ids );

		$this->setTestConfig( 'limit_view_unless_threshold', DEVELOPER );
		$t_result = $this->executeCommand( $t_issue_id, array( 'reporter_edit' => true ) );
		$this->assertTrue( $t_result['show']['reporter'] );
		$this->assertFalse( $t_result['permissions']['reporter_update'] );
		$this->assertArrayNotHasKey( 'reporters', $t_result['configs'] );
	}

	/**
	 * The issue has its values, as in the REST API, without the information
	 * that the page does not need.
	 */
	public function testIssue() {
		$this->enableFieldDependencies();
		$t_project_id = $this->createProject();
		foreach( array( '1.0', '2.0', '3.0' ) as $t_version ) {
			version_add( $t_project_id, $t_version, VERSION_RELEASED );
		}
		$t_references = array(
			'category' => category_add( $t_project_id, 'category' ),
			'reporter' => $this->createUser( REPORTER ),
			'handler' => $this->createUser( DEVELOPER ),
		);
		$t_enums = array(
			'view_state' => VS_PRIVATE,
			'priority' => HIGH,
			'severity' => MAJOR,
			'reproducibility' => 30,
			'status' => ASSIGNED,
			'resolution' => 20,
			'projection' => 70,
			'eta' => 40,
		);
		$t_versions = array( 'version' => '1.0', 'target_version' => '2.0', 'fixed_in_version' => '3.0' );
		$t_texts = array(
			'platform' => 'platform 1',
			'os' => 'os 1',
			'os_build' => 'os build 1',
			'build' => 'build 1',
			'summary' => 'summary 1',
			'description' => 'description 1',
			'steps_to_reproduce' => 'steps 1',
			'additional_information' => 'info 1',
		);
		$t_fields = $t_enums + $t_versions + $t_texts;
		foreach( $t_references as $t_field => $t_id ) {
			$t_fields[$t_field . '_id'] = $t_id;
		}
		$t_issue_id = $this->createIssue( $t_project_id, $t_fields );

		$t_issue = $this->executeCommand( $t_issue_id )['issue'];

		$this->assertSame( $t_issue_id, $t_issue['id'] );
		$this->assertSame( $t_project_id, $t_issue['project']['id'] );
		foreach( $t_references + $t_enums as $t_field => $t_id ) {
			$this->assertSame( $t_id, (int)$t_issue[$t_field]['id'], "Field '$t_field'" );
		}
		foreach( $t_versions as $t_field => $t_name ) {
			$this->assertSame( $t_name, $t_issue[$t_field]['name'], "Field '$t_field'" );
		}
		foreach( $t_texts as $t_field => $t_text ) {
			$this->assertSame( $t_text, $t_issue[$t_field], "Field '$t_field'" );
		}
		$this->assertSame( (int)bug_get_field( $t_issue_id, 'date_submitted' ), strtotime( $t_issue['created_at'] ) );
		$this->assertSame( (int)bug_get_field( $t_issue_id, 'last_updated' ), strtotime( $t_issue['updated_at'] ) );
		foreach( array( 'due_date', 'overdue', 'history', 'notes', 'relationships' ) as $t_field ) {
			$this->assertArrayNotHasKey( $t_field, $t_issue );
		}
	}

	/**
	 * The issue has the values that the form would otherwise clear, even if
	 * the REST API leaves them out.
	 */
	public function testIssueHasValuesOfAllFieldsShown() {
		$this->enableFieldDependencies();
		$t_project_id = $this->createProject();
		version_add( $t_project_id, '2.0', VERSION_FUTURE );
		$t_issue_id = $this->createIssue( $t_project_id, array(
			'platform' => 'platform 1',
			'os' => 'os 1',
			'os_build' => 'os build 1',
			'target_version' => '2.0',
		) );
		$this->setTestConfig( 'allow_freetext_in_profile_fields', OFF );
		$this->setTestConfig( 'roadmap_view_threshold', NOBODY );

		$t_issue = $this->executeCommand( $t_issue_id )['issue'];
		$this->assertSame( 'platform 1', $t_issue['platform'] );
		$this->assertSame( 'os 1', $t_issue['os'] );
		$this->assertSame( 'os build 1', $t_issue['os_build'] );
		$this->assertSame( '2.0', $t_issue['target_version']['name'] );

		$this->setTestConfig( 'roadmap_update_threshold', NOBODY );
		$this->assertArrayNotHasKey( 'target_version', $this->executeCommand( $t_issue_id )['issue'] );
	}

	/**
	 * The tags of the issue have the user who attached them, and all the tags
	 * are listed for users who can attach them.
	 */
	public function testTags() {
		$this->setTestConfig( 'bug_update_page_fields', array( 'tags' ) );
		$this->setTestConfig( 'tag_view_threshold', UPDATER );
		$this->setTestConfig( 'tag_attach_threshold', UPDATER );
		$t_issue_id = $this->createIssue( 1 );
		$t_admin_id = auth_get_current_user_id();
		$t_suffix = rand( 1, 1000000 );
		$t_first_id = $this->createTag( 'tag-a-' . $t_suffix );
		$t_second_id = $this->createTag( 'tag-b-' . $t_suffix );
		$t_other_id = $this->createTag( 'tag-c-' . $t_suffix );
		$t_user_id = $this->loginAsUser( UPDATER );
		$this->assertArrayNotHasKey( 'tags', $this->executeCommand( $t_issue_id )['issue'] );

		tag_bug_attach( $t_second_id, $t_issue_id, $t_user_id );
		tag_bug_attach( $t_first_id, $t_issue_id, $t_admin_id );
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertSame(
			array(
				array( 'id' => $t_first_id, 'name' => 'tag-a-' . $t_suffix, 'user_id' => $t_admin_id ),
				array( 'id' => $t_second_id, 'name' => 'tag-b-' . $t_suffix, 'user_id' => $t_user_id ),
			),
			$t_result['issue']['tags'] );
		$t_ids = array_column( $t_result['configs']['tags'], 'id' );
		foreach( array( $t_first_id, $t_second_id, $t_other_id ) as $t_id ) {
			$this->assertContains( $t_id, $t_ids );
		}

		$this->setTestConfig( 'tag_attach_threshold', DEVELOPER );
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertTrue( $t_result['show']['tags'] );
		$this->assertCount( 2, $t_result['issue']['tags'] );
		$this->assertArrayNotHasKey( 'tags', $t_result['configs'] );

		$this->setTestConfig( 'tag_attach_threshold', UPDATER );
		$this->setTestConfig( 'tag_view_threshold', DEVELOPER );
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertArrayNotHasKey( 'tags', $t_result['issue'] );
		$this->assertArrayNotHasKey( 'tags', $t_result['configs'] );
	}

	/**
	 * The attachments are those of the issue that the user can view, without
	 * the ones of its notes.
	 */
	public function testAttachments() {
		$this->setTestConfig( 'allow_file_upload', ON );
		$this->setTestConfig( 'file_upload_method', DATABASE );
		$this->setTestConfig( 'view_attachments_threshold', UPDATER );
		$t_issue_id = $this->createIssue( 1 );
		$t_note_id = bugnote_add( $t_issue_id, 'Note with a file.' );
		$this->addFile( $t_issue_id, 'issue.txt' );
		$this->addFile( $t_issue_id, 'note.txt', $t_note_id );
		$this->loginAsUser( UPDATER );

		$t_attachments = $this->executeCommand( $t_issue_id )['issue']['attachments'];
		$this->assertSame( array( 'issue.txt' ), array_column( $t_attachments, 'filename' ) );
		$this->assertSame( array( 4 ), array_column( $t_attachments, 'size' ) );

		$this->setTestConfig( 'view_attachments_threshold', DEVELOPER );
		$this->assertArrayNotHasKey( 'attachments', $this->executeCommand( $t_issue_id )['issue'] );
	}

	/**
	 * The upload limits are returned only if the user can add attachments,
	 * which the reporter of the issue may do without the access level.
	 */
	public function testAttachmentLimits() {
		$this->setTestConfig( 'bug_update_page_fields', array( 'attachments' ) );
		$this->setTestConfig( 'allow_file_upload', ON );
		$this->setTestConfig( 'allow_reporter_upload', ON );
		$this->setTestConfig( 'upload_bug_file_threshold', DEVELOPER );
		$this->setTestConfig( 'file_upload_max_num', 5 );
		$t_other_issue_id = $this->createIssue( 1 );
		$t_user_id = $this->loginAsUser( UPDATER );
		$t_issue_id = $this->createIssue( 1, array( 'reporter_id' => $t_user_id ) );

		$t_result = $this->executeCommand( $t_other_issue_id );
		$this->assertTrue( $t_result['show']['attachments'] );
		$this->assertFalse( $t_result['permissions']['attachment_add'] );
		$this->assertArrayNotHasKey( 'attach_max_file_count', $t_result['configs'] );
		$this->assertArrayNotHasKey( 'attach_max_file_size', $t_result['configs'] );

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertTrue( $t_result['permissions']['attachment_add'] );
		$this->assertSame( 5, $t_result['configs']['attach_max_file_count'] );
		$this->assertSame( file_get_max_file_size(), $t_result['configs']['attach_max_file_size'] );

		# At least one file is always allowed.
		$this->setTestConfig( 'file_upload_max_num', 0 );
		$this->assertSame( 1, $this->executeCommand( $t_issue_id )['configs']['attach_max_file_count'] );

		$this->setTestConfig( 'allow_file_upload', OFF );
		$this->assertFalse( $this->executeCommand( $t_issue_id )['permissions']['attachment_add'] );
	}

	/**
	 * The issue is added to the issues that the user visited.
	 */
	public function testMarksIssueAsVisited() {
		$t_issue_id = $this->createIssue( 1 );
		$this->loginAsUser( UPDATER );
		$this->assertSame( array(), last_visited_get_array() );

		$this->executeCommand( $t_issue_id );
		$this->assertEquals( array( $t_issue_id ), last_visited_get_array() );
	}

	/**
	 * The warning level of the due date is returned only if there is one.
	 */
	public function testOverdue() {
		$this->enableFieldDependencies();
		$this->setTestConfig( 'due_date_warning_levels', array( 0, 7 * SECONDS_PER_DAY ) );

		$t_levels = array( 0 => -SECONDS_PER_DAY, 1 => SECONDS_PER_DAY );
		foreach( $t_levels as $t_level => $t_offset ) {
			$t_due_date = time() + $t_offset;
			$t_issue_id = $this->createIssue( 1, array( 'due_date' => $t_due_date ) );
			$t_issue = $this->executeCommand( $t_issue_id )['issue'];
			$this->assertSame( $t_level, $t_issue['overdue'] );
			$this->assertSame( $t_due_date, strtotime( $t_issue['due_date'] ) );
		}

		$t_issue_id = $this->createIssue( 1, array( 'due_date' => time() + 30 * SECONDS_PER_DAY ) );
		$t_issue = $this->executeCommand( $t_issue_id )['issue'];
		$this->assertArrayHasKey( 'due_date', $t_issue );
		$this->assertArrayNotHasKey( 'overdue', $t_issue );
	}

	/**
	 * The categories are the enabled ones of the issue's project, and the one
	 * of the issue even if it is disabled.
	 */
	public function testCategory() {
		$t_project_id = $this->createProject();
		$t_enabled_id = category_add( $t_project_id, 'enabled category' );
		$t_disabled_id = category_add( $t_project_id, 'disabled category' );
		$t_enabled_issue_id = $this->createIssue( $t_project_id, array( 'category_id' => $t_enabled_id ) );
		$t_disabled_issue_id = $this->createIssue( $t_project_id, array( 'category_id' => $t_disabled_id ) );
		category_update( $t_disabled_id, 'disabled category', NO_USER, CATEGORY_STATUS_DISABLED );
		category_cache_flush();

		$t_result = $this->executeCommand( $t_enabled_issue_id );
		$t_ids = array_column( $t_result['configs']['category'], 'id' );
		$this->assertContains( $t_enabled_id, $t_ids );
		$this->assertNotContains( $t_disabled_id, $t_ids );

		$t_result = $this->executeCommand( $t_disabled_issue_id );
		$t_enabled = array_column( $t_result['configs']['category'], 'enabled', 'id' );
		$this->assertFalse( $t_enabled[$t_disabled_id] );
		$this->assertTrue( $t_enabled[$t_enabled_id] );
		$this->assertArrayNotHasKey( 'category', $t_result['defaults'] );

		$this->setTestConfig( 'bug_update_page_fields', array() );
		$t_result = $this->executeCommand( $t_disabled_issue_id );
		$this->assertArrayNotHasKey( 'category', $t_result['configs'] );
	}

	/**
	 * The only category is selected for an issue without one, only when a
	 * category is required.
	 */
	public function testOnlyCategoryIsDefaultWhenRequired() {
		$t_project_id = $this->createProject();
		$this->setTestConfig( 'allow_no_category', ON );
		$t_issue_id = $this->createIssue( $t_project_id, array( 'category_id' => 0 ) );

		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertFalse( $t_result['configs']['category_required'] );
		$this->assertCount( 1, $t_result['configs']['category'], 'Only the global category is expected' );
		$this->assertSame( array(), $t_result['defaults'] );

		$this->setTestConfig( 'allow_no_category', OFF );
		$t_result = $this->executeCommand( $t_issue_id );
		$this->assertTrue( $t_result['configs']['category_required'] );
		$this->assertSame( $t_result['configs']['category'][0]['id'], $t_result['defaults']['category'] );

		$t_category_issue_id = $this->createIssue( $t_project_id );
		$this->assertSame( array(), $this->executeCommand( $t_category_issue_id )['defaults'] );

		category_add( $t_project_id, 'second category' );
		$this->assertSame( array(), $this->executeCommand( $t_issue_id )['defaults'] );
	}

	/**
	 * The enumeration lists are returned only for the fields shown.
	 */
	public function testEnumLists() {
		$this->enableFieldDependencies();
		$t_issue_id = $this->createIssue( 1 );
		$t_enums = array( 'view_state', 'priority', 'severity', 'reproducibility', 'resolution', 'projection', 'eta' );

		$t_configs = $this->executeCommand( $t_issue_id )['configs'];
		foreach( $t_enums as $t_enum ) {
			$this->assertSame( prepare_enum_list( $t_enum ), $t_configs[$t_enum], "List '$t_enum'" );
		}

		$this->setTestConfig( 'bug_update_page_fields', array( 'severity' ) );
		$t_configs = $this->executeCommand( $t_issue_id )['configs'];
		$this->assertSame( array( 'severity' ), array_values( array_intersect( $t_enums, array_keys( $t_configs ) ) ) );
	}

	/**
	 * The statuses are those the user can set, in ascending order. The
	 * reporter can close a resolved issue without the access level for it.
	 */
	public function testStatusList() {
		$this->setTestConfig( 'bug_update_page_fields', array( 'status' ) );
		$this->setTestConfig( 'status_enum_workflow', array(
			ACKNOWLEDGED => '80:resolved,20:feedback,90:closed',
			RESOLVED => '20:feedback',
		) );
		$this->setTestConfig( 'set_status_threshold', array( CLOSED => DEVELOPER ) );
		$this->setTestConfig( 'update_bug_status_threshold', UPDATER );
		$this->setTestConfig( 'allow_reporter_close', ON );
		$this->setTestConfig( 'bug_readonly_status_threshold', CLOSED );
		$t_other_id = $this->createIssue( 1, array( 'status' => RESOLVED, 'resolution' => FIXED ) );
		$t_user_id = $this->loginAsUser( UPDATER );
		$t_issue_id = $this->createIssue( 1, array( 'status' => ACKNOWLEDGED ) );
		$t_resolved_id = $this->createIssue( 1, array(
			'status' => RESOLVED,
			'resolution' => FIXED,
			'reporter_id' => $t_user_id,
		) );

		$this->assertSame( array( FEEDBACK, ACKNOWLEDGED, RESOLVED ), $this->getStatusIds( $t_issue_id ) );
		$this->assertSame( array( FEEDBACK, RESOLVED, CLOSED ), $this->getStatusIds( $t_resolved_id ) );
		$this->assertSame( array( FEEDBACK, RESOLVED ), $this->getStatusIds( $t_other_id ) );
	}

	/**
	 * The handlers are the users who can handle issues in the project, and
	 * the handler of the issue.
	 */
	public function testHandlerList() {
		$t_project_id = $this->createProject();
		$t_updater_id = $this->createUser( UPDATER );
		$t_reporter_id = $this->createUser( REPORTER );
		$t_handler_id = $this->createUser( REPORTER );
		$t_issue_id = $this->createIssue( $t_project_id, array( 'handler_id' => $t_handler_id ) );
		$this->setTestConfig( 'bug_update_page_fields', array( 'handler' ) );
		$this->setTestConfig( 'handle_bug_threshold', DEVELOPER );
		config_set( 'handle_bug_threshold', UPDATER, NO_USER, $t_project_id );

		$t_ids = array_column( $this->executeCommand( $t_issue_id )['configs']['handlers'], 'id' );
		$this->assertContains( $t_updater_id, $t_ids );
		$this->assertContains( $t_handler_id, $t_ids );
		$this->assertNotContains( $t_reporter_id, $t_ids );
	}

	/**
	 * Unreleased product versions are listed only to users with the threshold,
	 * the target versions are the future ones, and the fixed in versions are
	 * all of them. The version of the issue is always listed.
	 */
	public function testVersionLists() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'released', VERSION_RELEASED );
		version_add( $t_project_id, 'future', VERSION_FUTURE );
		version_add( $t_project_id, 'obsolete', VERSION_RELEASED, '', null, true );
		$t_issue_id = $this->createIssue( $t_project_id );
		$t_obsolete_id = $this->createIssue( $t_project_id, array(
			'version' => 'obsolete',
			'target_version' => 'obsolete',
			'fixed_in_version' => 'obsolete',
		) );

		$this->enableFieldDependencies();
		$this->setTestConfig( 'roadmap_update_threshold', UPDATER );
		$this->setTestConfig( 'report_issues_for_unreleased_versions_threshold', UPDATER );
		$this->loginAsUser( UPDATER );

		$t_configs = $this->executeCommand( $t_issue_id )['configs'];
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_configs['version'] ) );
		$this->assertSame( array( 'future' ), $this->sortedNames( $t_configs['target_version'] ) );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_configs['fixed_in_version'] ) );

		$this->setTestConfig( 'report_issues_for_unreleased_versions_threshold', DEVELOPER );
		$t_configs = $this->executeCommand( $t_issue_id )['configs'];
		$this->assertSame( array( 'released' ), $this->sortedNames( $t_configs['version'] ) );

		$t_configs = $this->executeCommand( $t_obsolete_id )['configs'];
		$this->assertSame( array( 'obsolete', 'released' ), $this->sortedNames( $t_configs['version'] ) );
		$this->assertSame( array( 'future', 'obsolete' ), $this->sortedNames( $t_configs['target_version'] ) );
		$this->assertSame( array( 'future', 'obsolete', 'released' ), $this->sortedNames( $t_configs['fixed_in_version'] ) );
	}

	/**
	 * The profile field lists are returned for the fields shown, only when
	 * free text is not allowed.
	 */
	public function testProfileFieldLists() {
		$this->setTestConfig( 'enable_profiles', ON );
		$this->setTestConfig( 'allow_freetext_in_profile_fields', OFF );
		$this->setTestConfig( 'bug_update_page_fields', array( 'platform', 'os' ) );
		$t_issue_id = $this->createIssue( 1 );
		$t_user_id = $this->loginAsUser( UPDATER );
		$t_profile_id = profile_create( $t_user_id, 'platform 1', 'os 1', 'build 1', 'description' );

		try {
			$t_configs = $this->executeCommand( $t_issue_id )['configs'];
			$this->assertFalse( $t_configs['profile_freetext'] );
			$this->assertSame( array( array( 'name' => 'platform 1' ) ), $t_configs['platform'] );
			$this->assertSame( array( array( 'name' => 'os 1' ) ), $t_configs['os'] );
			$this->assertArrayNotHasKey( 'os_build', $t_configs );

			$this->setTestConfig( 'allow_freetext_in_profile_fields', ON );
			$t_configs = $this->executeCommand( $t_issue_id )['configs'];
			$this->assertTrue( $t_configs['profile_freetext'] );
			$this->assertArrayNotHasKey( 'platform', $t_configs );
			$this->assertArrayNotHasKey( 'os', $t_configs );
		} finally {
			profile_delete( $t_user_id, $t_profile_id );
		}
	}

	/**
	 * Custom fields shown on the update page are returned if the user can
	 * write to them.
	 */
	public function testCustomFields() {
		$t_shown_id = $this->createCustomField( 'shown', ANYBODY, true, false );
		$t_required_id = $this->createCustomField( 'required', ANYBODY, false, true );
		$t_hidden_id = $this->createCustomField( 'hidden', ANYBODY, false, false );
		$t_restricted_id = $this->createCustomField( 'restricted', DEVELOPER, true, false );
		$t_issue_id = $this->createIssue( 1 );

		$this->loginAsUser( DEVELOPER );
		$t_ids = array_column( $this->executeCommand( $t_issue_id )['configs']['custom_fields'], 'id' );
		$this->assertContainsEquals( $t_shown_id, $t_ids );
		$this->assertContainsEquals( $t_required_id, $t_ids );
		$this->assertNotContainsEquals( $t_hidden_id, $t_ids );
		$this->assertContainsEquals( $t_restricted_id, $t_ids );

		$this->loginAsUser( UPDATER );
		$t_ids = array_column( $this->executeCommand( $t_issue_id )['configs']['custom_fields'], 'id' );
		$this->assertContainsEquals( $t_shown_id, $t_ids );
		$this->assertNotContainsEquals( $t_restricted_id, $t_ids );
	}

	/**
	 * Runs the command for an issue.
	 *
	 * @param int   $p_issue_id The issue id.
	 * @param array $p_query    Other query fields.
	 *
	 * @return array The command result.
	 */
	private function executeCommand( int $p_issue_id, array $p_query = array() ): array {
		$t_command = new \IssueUpdatePageCommand( array( 'query' => array( 'issue_id' => $p_issue_id ) + $p_query ) );

		return $t_command->execute();
	}

	/**
	 * Asserts that the command rejects the query, and does not leave the
	 * project it validated against as the project override.
	 *
	 * @param array $p_query      The command query.
	 * @param int   $p_error_code The expected error code.
	 */
	private function assertRejected( array $p_query, int $p_error_code ): void {
		$t_override = project_override_get();

		try {
			$t_command = new \IssueUpdatePageCommand( array( 'query' => $p_query ) );
			$t_command->execute();
			$this->fail( 'ClientException expected' );
		} catch( ClientException $e ) {
			$this->assertSame( $p_error_code, $e->getCode() );
		}

		$this->assertSame( $t_override, project_override_get() );
	}

	/**
	 * Enables all the fields and the settings they depend on.
	 */
	private function enableFieldDependencies(): void {
		$this->setTestConfig( 'bug_update_page_fields', array_keys( self::FIELDS ) );
		$this->setTestConfig( 'enable_eta', ON );
		$this->setTestConfig( 'enable_projection', ON );
		$this->setTestConfig( 'show_product_version', ON );
		$this->setTestConfig( 'enable_product_build', ON );
		$this->setTestConfig( 'enable_profiles', ON );
		$this->setTestConfig( 'time_tracking_enabled', ON );
		$this->setTestConfig( 'due_date_view_threshold', UPDATER );
		$this->setTestConfig( 'due_date_update_threshold', UPDATER );
		$this->setTestConfig( 'private_bugnote_threshold', UPDATER );
		$this->setTestConfig( 'allow_file_upload', ON );
	}

	/**
	 * Gets the show flags of the fields that can be enabled for the page,
	 * without the one of the note.
	 *
	 * @param array $p_result The command result.
	 *
	 * @return array The show flags, keyed by field.
	 */
	private function getFieldFlags( array $p_result ): array {
		$t_show = $p_result['show'];
		unset( $t_show['note_private'] );

		return $t_show;
	}

	/**
	 * Gets the ids of the statuses listed for an issue.
	 *
	 * @param int $p_issue_id The issue id.
	 *
	 * @return int[] The status ids.
	 */
	private function getStatusIds( int $p_issue_id ): array {
		return array_column( $this->executeCommand( $p_issue_id )['configs']['status'], 'id' );
	}

	/**
	 * Gets the sorted names of the entries of a list.
	 *
	 * @param array $p_list The list of entries.
	 *
	 * @return string[] The sorted names.
	 */
	private function sortedNames( array $p_list ): array {
		$t_names = array_column( $p_list, 'name' );
		sort( $t_names );

		return $t_names;
	}

	/**
	 * Creates a user with the access level, and logs in as the user.
	 *
	 * @param int $p_access_level The access level of the user.
	 *
	 * @return int The user id.
	 */
	private function loginAsUser( int $p_access_level ): int {
		$t_user_id = $this->createUser( $p_access_level );
		$this->assertTrue( auth_attempt_script_login( user_get_username( $t_user_id ), 'password' ), 'Login failed' );

		return $t_user_id;
	}

	/**
	 * Sets a global configuration, restoring it when the test ends.
	 *
	 * @param string $p_config The configuration option name.
	 * @param mixed  $p_value  The value.
	 */
	private function setTestConfig( string $p_config, $p_value ): void {
		$t_old = $this->setConfig( $p_config, $p_value );
		if( !array_key_exists( $p_config, $this->config_backup ) ) {
			$this->config_backup[$p_config] = $t_old;
		}
	}
	/**
	 * Creates a user.
	 *
	 * @param int $p_access_level The access level of the user.
	 *
	 * @return int The user id.
	 */
	private function createUser( int $p_access_level ): int {
		$t_username = 'issue_update_page_' . rand( 1, 1000000 );
		user_create( $t_username, 'password', $t_username . '@localhost.localdomain', $p_access_level, false, true );
		$t_user_id = (int)user_get_id_by_name( $t_username );
		$this->user_ids[] = $t_user_id;

		return $t_user_id;
	}
	/**
	 * Creates a project.
	 *
	 * @return int The project id.
	 */
	private function createProject(): int {
		$t_project_id = project_create(
			__CLASS__ . ' ' . rand( 1, 1000000 ),
			'Test project for IssueUpdatePageCommand.',
			30 # release
		);
		$this->project_ids[] = $t_project_id;

		# The caches of the project hierarchy and categories do not know the
		# new project, which would not inherit the global categories.
		foreach( array( 'hierarchy', 'inheritance' ) as $t_cache ) {
			foreach( array( '', '_enabled', '_all' ) as $t_suffix ) {
				$GLOBALS['g_cache_project_' . $t_cache . $t_suffix] = null;
			}
		}
		category_cache_flush();

		return $t_project_id;
	}
	/**
	 * Creates an issue as the current user.
	 *
	 * @param int   $p_project_id The project id.
	 * @param array $p_fields     The BugData fields to set.
	 *
	 * @return int The issue id.
	 */
	private function createIssue( int $p_project_id, array $p_fields = array() ): int {
		$t_issue = new \BugData();
		$t_issue->project_id = $p_project_id;
		$t_issue->summary = __CLASS__ . ': issue ' . rand( 1, 1000000 );
		$t_issue->description = 'Issue used by IssueUpdatePageCommand tests.';
		$t_issue->category_id = 1;
		foreach( $p_fields as $t_field => $t_value ) {
			$t_issue->$t_field = $t_value;
		}

		$t_issue_id = (int)$t_issue->create();
		$this->issue_ids[] = $t_issue_id;

		return $t_issue_id;
	}
	/**
	 * Creates a tag.
	 *
	 * @param string $p_name The tag name.
	 *
	 * @return int The tag id.
	 */
	private function createTag( string $p_name ): int {
		$t_tag_id = (int)tag_create( $p_name );
		$this->tag_ids[] = $t_tag_id;

		return $t_tag_id;
	}

	/**
	 * Attaches a file of 4 bytes to an issue, or to one of its notes.
	 *
	 * @param int    $p_issue_id The issue id.
	 * @param string $p_name     The file name.
	 * @param int    $p_note_id  The note id, or 0 for none.
	 */
	private function addFile( int $p_issue_id, string $p_name, int $p_note_id = 0 ): void {
		$t_path = tempnam( sys_get_temp_dir(), 'mantis' );
		file_put_contents( $t_path, 'test' );
		$t_file = array( 'name' => $p_name, 'tmp_name' => $t_path, 'type' => 'text/plain', 'browser_upload' => false );
		file_add( $p_issue_id, $t_file, 'bug', '', '', null, 0, true, $p_note_id );
		if( file_exists( $t_path ) ) {
			unlink( $t_path );
		}
	}

	/**
	 * Creates a text custom field linked to the test project 1.
	 *
	 * @param string $p_name          The name suffix.
	 * @param int    $p_access_level  The access level required to write.
	 * @param bool   $p_display       Whether it is displayed on the update page.
	 * @param bool   $p_require       Whether it is required on the update page.
	 *
	 * @return int The custom field id.
	 */
	private function createCustomField( string $p_name, int $p_access_level, bool $p_display, bool $p_require ): int {
		$t_field_id = custom_field_create( __CLASS__ . ' ' . $p_name . ' ' . rand( 1, 1000000 ) );
		$this->custom_field_ids[] = $t_field_id;

		custom_field_update( $t_field_id, array(
			'name' => custom_field_get_field( $t_field_id, 'name' ),
			'type' => CUSTOM_FIELD_TYPE_STRING,
			'possible_values' => '',
			'default_value' => '',
			'valid_regexp' => '',
			'access_level_r' => ANYBODY,
			'access_level_rw' => $p_access_level,
			'length_min' => 0,
			'length_max' => 0,
			'require_report' => false,
			'require_update' => $p_require,
			'display_report' => true,
			'display_update' => $p_display,
			'display_resolved' => false,
			'display_closed' => false,
			'filter_by' => false,
		) );
		custom_field_link( $t_field_id, 1 );

		return $t_field_id;
	}}
