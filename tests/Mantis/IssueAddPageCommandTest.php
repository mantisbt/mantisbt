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
 * Test cases for IssueAddPageCommand
 *
 * @package    Tests
 * @subpackage IssueAddPageCommand
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 *
 * @noinspection PhpIllegalPsrClassPathInspection
 */

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;
use MantisEnum;

/**
 * PHPUnit tests for IssueAddPageCommand
 */
class IssueAddPageCommandTest extends MantisCoreBase {
	/**
	 * All the fields that can be enabled on the report page.
	 */
	private const ALL_FIELDS = array(
		'additional_info', 'attachments', 'category_id', 'due_date', 'eta',
		'handler', 'monitors', 'os', 'os_build', 'platform', 'priority',
		'product_build', 'product_version', 'reproducibility', 'resolution',
		'severity', 'status', 'steps_to_reproduce', 'tags', 'target_version',
		'view_state',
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
	 * A project that does not exist, a missing project and ALL_PROJECTS are
	 * rejected, and no project is left pushed.
	 */
	public function testRejectsInvalidProject() {
		$this->assertRejected( array(), ERROR_GPC_VAR_NOT_FOUND );
		$this->assertRejected( array( 'project_id' => 'abc' ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'project_id' => ALL_PROJECTS ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'project_id' => 999999 ), ERROR_PROJECT_NOT_FOUND );
	}

	/**
	 * An invalid or missing issue to clone is rejected.
	 */
	public function testRejectsInvalidCloneIssue() {
		$this->assertRejected( array( 'clone_issue_id' => 'abc' ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'clone_issue_id' => 0 ), ERROR_INVALID_FIELD_VALUE );
		$this->assertRejected( array( 'clone_issue_id' => 999999 ), ERROR_BUG_NOT_FOUND );
	}

	/**
	 * A due date that is not a timestamp is rejected.
	 */
	public function testRejectsInvalidDueDate() {
		$this->assertRejected( array( 'project_id' => 1, 'due_date' => 'tomorrow' ), ERROR_INVALID_FIELD_VALUE );
	}

	/**
	 * The result has the project, and the project override is restored.
	 */
	public function testReturnsProjectAndRestoresProjectOverride() {
		$t_project_id = $this->createProject();

		project_override( 1 );
		$t_result = $this->executeCommand( array( 'project_id' => $t_project_id ) );

		$this->assertSame( $t_project_id, $t_result['project_id'] );
		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * The project is reported as changed only when it is not the current
	 * project of the user, as when cloning an issue of another project.
	 */
	public function testProjectChangedComparesWithCurrentProject() {
		$t_project_id = $this->createProject();
		$t_issue_id = $this->createIssue( $t_project_id );
		$t_own_issue_id = $this->createIssue( 1 );

		project_override( 1 );
		$this->assertFalse( $this->executeCommand( array( 'project_id' => 1 ) )['project_changed'] );
		$this->assertFalse( $this->executeCommand( array( 'clone_issue_id' => $t_own_issue_id ) )['project_changed'] );
		$this->assertTrue( $this->executeCommand( array( 'project_id' => $t_project_id ) )['project_changed'] );
		$this->assertTrue( $this->executeCommand( array( 'clone_issue_id' => $t_issue_id ) )['project_changed'] );

		project_override( $t_project_id );
		$this->assertTrue( $this->executeCommand( array( 'project_id' => 1 ) )['project_changed'] );
		$this->assertFalse( $this->executeCommand( array( 'clone_issue_id' => $t_issue_id ) )['project_changed'] );
	}

	/**
	 * The user must have the report threshold of the project: the boundary
	 * is the user's access level.
	 */
	public function testReportThresholdBoundary() {
		$this->loginAsReporter();

		$this->setTestConfig( 'report_bug_threshold', REPORTER );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertSame( 1, $t_result['project_id'] );

		$this->setTestConfig( 'report_bug_threshold', UPDATER );
		$this->assertRejected( array( 'project_id' => 1 ), ERROR_ACCESS_DENIED );
	}

	/**
	 * The report threshold of the project of the cloned issue applies, not
	 * the one of the project in the query.
	 */
	public function testCloneChecksReportThresholdOfIssueProject() {
		$t_project_id = $this->createProject();
		$t_issue_id = $this->createIssue( $t_project_id );
		$this->loginAsReporter();

		config_set( 'report_bug_threshold', UPDATER, NO_USER, $t_project_id );
		$this->assertRejected(
			array( 'clone_issue_id' => $t_issue_id, 'project_id' => 1 ),
			ERROR_ACCESS_DENIED );

		config_set( 'report_bug_threshold', REPORTER, NO_USER, $t_project_id );
		$t_result = $this->executeCommand( array( 'clone_issue_id' => $t_issue_id ) );
		$this->assertSame( $t_project_id, $t_result['project_id'] );
	}

	/**
	 * An issue that the user cannot view cannot be cloned.
	 */
	public function testCloneRequiresViewAccess() {
		$t_public_id = $this->createIssue( 1, array( 'view_state' => VS_PUBLIC ) );
		$t_private_id = $this->createIssue( 1, array( 'view_state' => VS_PRIVATE ) );
		$this->loginAsReporter();

		$t_result = $this->executeCommand( array( 'clone_issue_id' => $t_public_id ) );
		$this->assertSame( 1, $t_result['project_id'] );

		$this->assertRejected( array( 'clone_issue_id' => $t_private_id ), ERROR_ACCESS_DENIED );
	}

	/**
	 * A read-only issue cannot be cloned.
	 */
	public function testCloneRejectsReadOnlyIssue() {
		$t_issue_id = $this->createIssue( 1 );

		$t_result = $this->executeCommand( array( 'clone_issue_id' => $t_issue_id ) );
		$this->assertSame( 1, $t_result['project_id'] );

		$this->setTestConfig( 'bug_readonly_status_threshold', bug_get_field( $t_issue_id, 'status' ) );
		$this->setTestConfig( 'update_readonly_bug_threshold', NOBODY );
		$this->assertRejected( array( 'clone_issue_id' => $t_issue_id ), ERROR_BUG_READ_ONLY_ACTION_DENIED );
	}

	/**
	 * Only the fields enabled for the report page are shown.
	 */
	public function testShowFollowsReportPageFields() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'category_id', 'severity', 'tags' ) );
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];

		# The profile selector depends on the user's profiles, not on the fields.
		unset( $t_show['profile_select'] );

		$t_expected_shown = array( 'category', 'severity', 'tags' );
		foreach( $t_show as $t_field => $t_shown ) {
			$this->assertSame(
				in_array( $t_field, $t_expected_shown ),
				$t_shown,
				"Field '$t_field'" );
		}

		$this->setTestConfig( 'bug_report_page_fields', array() );
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		unset( $t_show['profile_select'] );
		foreach( $t_show as $t_field => $t_shown ) {
			$this->assertFalse( $t_shown, "Field '$t_field'" );
		}
	}

	/**
	 * Fields that need an access level are shown only to users who have it:
	 * the boundary is the user's access level.
	 */
	public function testShowFollowsThresholds() {
		$this->setTestConfig( 'bug_report_page_fields', self::ALL_FIELDS );
		$this->setTestConfig( 'show_product_version', ON );
		$this->setTestConfig( 'due_date_view_threshold', REPORTER );
		$t_thresholds = array(
			'handler' => 'update_bug_assign_threshold',
			'monitors' => 'monitor_add_others_bug_threshold',
			'tags' => 'tag_attach_threshold',
			'view_state' => 'set_view_status_threshold',
			'due_date' => 'due_date_update_threshold',
			'target_version' => 'roadmap_update_threshold',
		);

		foreach( $t_thresholds as $t_field => $t_config ) {
			$this->setTestConfig( $t_config, REPORTER );
		}
		$this->loginAsReporter();
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		foreach( $t_thresholds as $t_field => $t_config ) {
			$this->assertTrue( $t_show[$t_field], "Field '$t_field' at threshold" );
		}

		foreach( $t_thresholds as $t_field => $t_config ) {
			$this->setTestConfig( $t_config, UPDATER );
		}
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		foreach( $t_thresholds as $t_field => $t_config ) {
			$this->assertFalse( $t_show[$t_field], "Field '$t_field' above threshold" );
		}
	}

	/**
	 * Provides the fields that can be enabled for the report page, with the
	 * key of the corresponding show flag.
	 *
	 * @return array[] The field and show flag key pairs.
	 */
	public static function providerFields(): array {
		$t_keys = array(
			'additional_info' => 'additional_info',
			'attachments' => 'attachments',
			'category_id' => 'category',
			'due_date' => 'due_date',
			'eta' => 'eta',
			'handler' => 'handler',
			'monitors' => 'monitors',
			'os' => 'os',
			'os_build' => 'os_build',
			'platform' => 'platform',
			'priority' => 'priority',
			'product_build' => 'product_build',
			'product_version' => 'product_version',
			'reproducibility' => 'reproducibility',
			'resolution' => 'resolution',
			'severity' => 'severity',
			'status' => 'status',
			'steps_to_reproduce' => 'steps_to_reproduce',
			'tags' => 'tags',
			'target_version' => 'target_version',
			'view_state' => 'view_state',
		);

		$t_data = array();
		foreach( $t_keys as $t_field => $t_key ) {
			$t_data[$t_field] = array( $t_field, $t_key );
		}

		return $t_data;
	}

	/**
	 * A field is shown when it is the only one enabled, and no other field
	 * is shown.
	 *
	 * @dataProvider providerFields
	 *
	 * @param string $p_field The field enabled for the report page.
	 * @param string $p_key   The key of its show flag.
	 */
	public function testFieldShownWhenEnabled( string $p_field, string $p_key ) {
		$this->enableFieldDependencies();
		$this->setTestConfig( 'bug_report_page_fields', array( $p_field ) );

		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		unset( $t_show['profile_select'] );

		$this->assertTrue( $t_show[$p_key], "Field '$p_field' is shown" );
		unset( $t_show[$p_key] );
		foreach( $t_show as $t_other => $t_shown ) {
			$this->assertFalse( $t_shown, "Field '$t_other' is hidden when only '$p_field' is enabled" );
		}
	}

	/**
	 * A field is hidden when it is the only one not enabled, and all the
	 * other fields are shown.
	 *
	 * @dataProvider providerFields
	 *
	 * @param string $p_field The field not enabled for the report page.
	 * @param string $p_key   The key of its show flag.
	 */
	public function testFieldHiddenWhenNotEnabled( string $p_field, string $p_key ) {
		$this->enableFieldDependencies();
		$t_fields = array_diff( self::ALL_FIELDS, array( $p_field ) );
		$this->setTestConfig( 'bug_report_page_fields', array_values( $t_fields ) );

		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		unset( $t_show['profile_select'] );

		$this->assertFalse( $t_show[$p_key], "Field '$p_field' is hidden" );
		unset( $t_show[$p_key] );
		foreach( $t_show as $t_other => $t_shown ) {
			$this->assertTrue( $t_shown, "Field '$t_other' is shown when only '$p_field' is not enabled" );
		}
	}

	/**
	 * A reporter does not see the fields that need a higher access level,
	 * and sees all the others.
	 */
	public function testReporterDoesNotSeePrivilegedFields() {
		$this->enableFieldDependencies();
		$this->setTestConfig( 'bug_report_page_fields', self::ALL_FIELDS );

		$t_privileged = array(
			'handler' => 'update_bug_assign_threshold',
			'monitors' => 'monitor_add_others_bug_threshold',
			'due_date' => 'due_date_update_threshold',
			'target_version' => 'roadmap_update_threshold',
		);
		foreach( $t_privileged as $t_config ) {
			$this->setTestConfig( $t_config, DEVELOPER );
		}
		$this->setTestConfig( 'due_date_view_threshold', REPORTER );
		$this->setTestConfig( 'tag_attach_threshold', REPORTER );
		$this->setTestConfig( 'set_view_status_threshold', REPORTER );

		$this->loginAsReporter();
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		unset( $t_show['profile_select'] );

		foreach( $t_show as $t_field => $t_shown ) {
			$this->assertSame(
				!array_key_exists( $t_field, $t_privileged ),
				$t_shown,
				"Field '$t_field' for a reporter" );
		}

		# An administrator has the access level, so sees them all.
		self::login();
		$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];
		foreach( array_keys( $t_privileged ) as $t_field ) {
			$this->assertTrue( $t_show[$t_field], "Field '$t_field' for an administrator" );
		}
	}

	/**
	 * Fields that are enabled for the report page are still hidden when the
	 * feature they depend on is disabled.
	 */
	public function testFieldHiddenWhenFeatureDisabled() {
		$this->enableFieldDependencies();
		$this->setTestConfig( 'bug_report_page_fields', self::ALL_FIELDS );

		$t_features = array(
			'enable_eta' => array( 'eta' ),
			'show_product_version' => array( 'product_version', 'product_build', 'target_version' ),
			'enable_product_build' => array( 'product_build' ),
			'enable_profiles' => array( 'platform', 'os', 'os_build' ),
			'allow_file_upload' => array( 'attachments' ),
		);

		foreach( $t_features as $t_config => $t_hidden_keys ) {
			$this->setTestConfig( $t_config, OFF );
			$t_show = $this->executeCommand( array( 'project_id' => 1 ) )['show'];

			foreach( $t_hidden_keys as $t_key ) {
				$this->assertFalse( $t_show[$t_key], "Field '$t_key' with '$t_config' off" );
			}

			# Turning the feature off hides only its own fields.
			unset( $t_show['profile_select'] );
			foreach( $t_features as $t_other_config => $t_other_keys ) {
				if( $t_other_config === $t_config ) {
					continue;
				}
				foreach( array_diff( $t_other_keys, $t_hidden_keys ) as $t_key ) {
					$this->assertTrue( $t_show[$t_key], "Field '$t_key' with only '$t_config' off" );
				}
			}

			$this->setTestConfig( $t_config, ON );
		}
	}

	/**
	 * The profile fields are shown only when profiles are enabled, and the
	 * profile selector only when the user has profiles.
	 */
	public function testProfiles() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'platform', 'os', 'os_build' ) );
		$this->setTestConfig( 'enable_profiles', ON );
		$this->setTestConfig( 'allow_freetext_in_profile_fields', ON );

		$t_user_id = $this->loginAsReporter();
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertTrue( $t_result['show']['platform'] );
		$this->assertTrue( $t_result['show']['os'] );
		$this->assertTrue( $t_result['show']['os_build'] );
		$this->assertFalse( $t_result['show']['profile_select'] );
		$this->assertTrue( $t_result['configs']['profile_freetext'] );

		$t_profile_id = profile_create( $t_user_id, 'platform', 'os', 'build', 'description' );
		try {
			$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
			$this->assertTrue( $t_result['show']['profile_select'] );
		} finally {
			profile_delete( $t_user_id, $t_profile_id );
		}

		$this->setTestConfig( 'enable_profiles', OFF );
		$this->setTestConfig( 'allow_freetext_in_profile_fields', OFF );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertFalse( $t_result['show']['platform'] );
		$this->assertFalse( $t_result['show']['os'] );
		$this->assertFalse( $t_result['show']['os_build'] );
		$this->assertArrayNotHasKey( 'profile_freetext', $t_result['configs'] );
	}

	/**
	 * Attachments are shown only when file uploads are enabled, and their
	 * limits are returned.
	 */
	public function testAttachments() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'attachments' ) );

		$this->setTestConfig( 'allow_file_upload', OFF );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertFalse( $t_result['show']['attachments'] );
		$this->assertArrayNotHasKey( 'attach_max_file_count', $t_result['configs'] );

		$this->setTestConfig( 'allow_file_upload', ON );
		$this->setTestConfig( 'file_upload_max_num', 5 );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertTrue( $t_result['show']['attachments'] );
		$this->assertSame( 5, $t_result['configs']['attach_max_file_count'] );
		$this->assertSame( file_get_max_file_size(), $t_result['configs']['attach_max_file_size'] );

		# The form always allows at least one file.
		$this->setTestConfig( 'file_upload_max_num', 0 );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertSame( 1, $t_result['configs']['attach_max_file_count'] );
	}

	/**
	 * A category is required unless issues without category are allowed.
	 */
	public function testCategoryRequiredFollowsConfig() {
		$this->setTestConfig( 'allow_no_category', ON );
		$this->assertFalse( $this->executeCommand( array( 'project_id' => 1 ) )['configs']['category_required'] );

		$this->setTestConfig( 'allow_no_category', OFF );
		$this->assertTrue( $this->executeCommand( array( 'project_id' => 1 ) )['configs']['category_required'] );
	}

	/**
	 * Unreleased versions can be selected only with the threshold: the
	 * boundary is the user's access level. Obsolete versions are listed only
	 * when selected.
	 */
	public function testProductVersionList() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'released', VERSION_RELEASED );
		version_add( $t_project_id, 'future', VERSION_FUTURE );
		version_add( $t_project_id, 'obsolete', VERSION_RELEASED, '', null, true );

		$this->setTestConfig( 'bug_report_page_fields', array( 'product_version' ) );
		$this->setTestConfig( 'show_product_version', ON );
		$this->loginAsReporter();
		$t_query = array( 'project_id' => $t_project_id );

		$this->setTestConfig( 'report_issues_for_unreleased_versions_threshold', REPORTER );
		$t_result = $this->executeCommand( $t_query );
		$this->assertTrue( $t_result['show']['product_version'] );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_result['configs']['product_version'] ) );

		$this->setTestConfig( 'report_issues_for_unreleased_versions_threshold', UPDATER );
		$t_result = $this->executeCommand( $t_query );
		$this->assertSame( array( 'released' ), $this->sortedNames( $t_result['configs']['product_version'] ) );

		$t_result = $this->executeCommand( $t_query + array( 'product_version' => 'obsolete' ) );
		$this->assertSame( array( 'obsolete', 'released' ), $this->sortedNames( $t_result['configs']['product_version'] ) );

		$t_entry = $t_result['configs']['product_version'][0];
		$this->assertSame( array( 'id', 'name', 'label' ), array_keys( $t_entry ) );
		$this->assertSame( (int)version_get_id( $t_entry['name'], $t_project_id ), $t_entry['id'] );

		$this->setTestConfig( 'show_product_version', OFF );
		$t_result = $this->executeCommand( $t_query );
		$this->assertFalse( $t_result['show']['product_version'] );
		$this->assertArrayNotHasKey( 'product_version', $t_result['configs'] );
	}

	/**
	 * The target versions are the future ones, with the selected one even if
	 * it is not.
	 */
	public function testTargetVersionList() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'released', VERSION_RELEASED );
		version_add( $t_project_id, 'future', VERSION_FUTURE );

		$this->setTestConfig( 'bug_report_page_fields', array( 'target_version' ) );
		$this->setTestConfig( 'show_product_version', ON );
		$t_query = array( 'project_id' => $t_project_id );

		$t_result = $this->executeCommand( $t_query );
		$this->assertSame( array( 'future' ), $this->sortedNames( $t_result['configs']['target_version'] ) );

		$t_result = $this->executeCommand( $t_query + array( 'target_version' => 'released' ) );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_result['configs']['target_version'] ) );

		$this->setTestConfig( 'bug_report_page_fields', array() );
		$this->assertArrayNotHasKey( 'target_version', $this->executeCommand( $t_query )['configs'] );
	}

	/**
	 * The product build is shown only when it is enabled.
	 */
	public function testProductBuildFollowsConfig() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'product_build' ) );
		$this->setTestConfig( 'show_product_version', ON );

		$this->setTestConfig( 'enable_product_build', ON );
		$this->assertTrue( $this->executeCommand( array( 'project_id' => 1 ) )['show']['product_build'] );

		$this->setTestConfig( 'enable_product_build', OFF );
		$this->assertFalse( $this->executeCommand( array( 'project_id' => 1 ) )['show']['product_build'] );
	}

	/**
	 * The status options are those the user can report with, and the
	 * default is the status of new issues.
	 */
	public function testStatus() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'status' ) );
		$this->setTestConfig( 'bug_submit_status', NEW_ );

		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertTrue( $t_result['show']['status'] );
		$this->assertSame( NEW_, $t_result['defaults']['status'] );

		$t_ids = array_column( $t_result['configs']['status'], 'id' );
		$this->assertContains( NEW_, $t_ids );
		$t_new = $t_result['configs']['status'][array_search( NEW_, $t_ids )];
		$this->assertSame( array( 'id', 'name', 'label' ), array_keys( $t_new ) );
		$this->assertSame( 'new', $t_new['name'] );
		$this->assertSame(
			MantisEnum::getLocalizedLabel( config_get( 'status_enum_string' ), lang_get( 'status_enum_string' ), NEW_ ),
			$t_new['label'] );

		$this->setTestConfig( 'bug_report_page_fields', array() );
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );
		$this->assertArrayNotHasKey( 'status', $t_result['configs'] );
	}

	/**
	 * Custom fields shown on the report page are returned if the user can
	 * write to them.
	 */
	public function testCustomFields() {
		$t_shown_id = $this->createCustomField( 'shown', ANYBODY, true, false );
		$t_required_id = $this->createCustomField( 'required', ANYBODY, false, true );
		$t_hidden_id = $this->createCustomField( 'hidden', ANYBODY, false, false );
		$t_admin_only_id = $this->createCustomField( 'admin_only', ADMINISTRATOR, true, false );

		$t_ids = $this->getCustomFieldIds( $this->executeCommand( array( 'project_id' => 1 ) ) );
		$this->assertContains( $t_shown_id, $t_ids );
		$this->assertContains( $t_required_id, $t_ids );
		$this->assertNotContains( $t_hidden_id, $t_ids );
		$this->assertContains( $t_admin_only_id, $t_ids );

		$this->loginAsReporter();
		$t_ids = $this->getCustomFieldIds( $this->executeCommand( array( 'project_id' => 1 ) ) );
		$this->assertContains( $t_shown_id, $t_ids );
		$this->assertNotContains( $t_admin_only_id, $t_ids );
	}

	/**
	 * Defaults come from the configuration of the project the issue is
	 * reported to.
	 */
	public function testDefaultsComeFromProjectConfig() {
		$t_project_id = $this->createProject();
		$this->setTestConfig( 'default_bug_severity', MINOR );
		$this->setTestConfig( 'default_bug_description', 'global description' );
		config_set( 'default_bug_severity', MAJOR, NO_USER, $t_project_id );
		config_set( 'default_bug_description', 'project description', NO_USER, $t_project_id );

		$t_defaults = $this->executeCommand( array( 'project_id' => 1 ) )['defaults'];
		$this->assertSame( MINOR, $t_defaults['severity'] );
		$this->assertSame( 'global description', $t_defaults['description'] );

		$t_defaults = $this->executeCommand( array( 'project_id' => $t_project_id ) )['defaults'];
		$this->assertSame( MAJOR, $t_defaults['severity'] );
		$this->assertSame( 'project description', $t_defaults['description'] );
	}

	/**
	 * The query replaces the defaults, with the right types, and what is not
	 * in the query keeps its default.
	 */
	public function testQueryOverridesDefaults() {
		$this->setTestConfig( 'default_bug_severity', MINOR );
		$this->setTestConfig( 'default_bug_priority', LOW );
		$this->setTestConfig( 'default_bug_description', 'default description' );
		$this->setTestConfig( 'default_bug_view_status', VS_PUBLIC );

		$t_defaults = $this->executeCommand( array( 'project_id' => 1 ) )['defaults'];
		$this->assertSame( MINOR, $t_defaults['severity'] );
		$this->assertSame( 'default description', $t_defaults['description'] );
		$this->assertSame( '', $t_defaults['summary'] );
		$this->assertSame( 0, $t_defaults['category_id'] );

		$t_defaults = $this->executeCommand( array(
			'project_id' => 1,
			'summary' => 'a summary',
			'description' => '',
			'severity' => '70',
			'view_state' => VS_PRIVATE,
			'category_id' => '1',
			'handler_id' => '2',
			'build' => 'b1',
			'platform' => 'p1',
			'os' => 'o1',
			'os_build' => 'ob1',
			'product_version' => '1.0',
			'target_version' => '2.0',
			'steps_to_reproduce' => 'steps',
			'additional_info' => 'info',
		) )['defaults'];

		$this->assertSame( 'a summary', $t_defaults['summary'] );
		$this->assertSame( '', $t_defaults['description'] );
		$this->assertSame( 70, $t_defaults['severity'] );
		$this->assertSame( LOW, $t_defaults['priority'] );
		$this->assertSame( VS_PRIVATE, $t_defaults['view_state'] );
		$this->assertSame( 1, $t_defaults['category_id'] );
		$this->assertSame( 2, $t_defaults['handler_id'] );
		$this->assertSame( 'b1', $t_defaults['build'] );
		$this->assertSame( 'p1', $t_defaults['platform'] );
		$this->assertSame( 'o1', $t_defaults['os'] );
		$this->assertSame( 'ob1', $t_defaults['os_build'] );
		$this->assertSame( '1.0', $t_defaults['product_version'] );
		$this->assertSame( '2.0', $t_defaults['target_version'] );
		$this->assertSame( 'steps', $t_defaults['steps_to_reproduce'] );
		$this->assertSame( 'info', $t_defaults['additional_info'] );
	}

	/**
	 * The due date is the configured default, unless the query has one,
	 * or an empty one for no due date.
	 */
	public function testDueDate() {
		$t_timestamp = 1893456000;
		$t_formatted = date( config_get( 'normal_date_format' ), $t_timestamp );

		$this->setTestConfig( 'due_date_default', '' );
		$t_defaults = $this->executeCommand( array( 'project_id' => 1 ) )['defaults'];
		$this->assertSame( '', $t_defaults['due_date'] );

		$t_defaults = $this->executeCommand( array( 'project_id' => 1, 'due_date' => (string)$t_timestamp ) )['defaults'];
		$this->assertSame( $t_formatted, $t_defaults['due_date'] );

		$this->setTestConfig( 'due_date_default', '+3 days' );
		$t_defaults = $this->executeCommand( array( 'project_id' => 1 ) )['defaults'];
		$this->assertSame( date( config_get( 'normal_date_format' ), strtotime( '+3 days' ) ), $t_defaults['due_date'] );

		$t_defaults = $this->executeCommand( array( 'project_id' => 1, 'due_date' => '' ) )['defaults'];
		$this->assertSame( '', $t_defaults['due_date'] );
	}

	/**
	 * A cloned issue is reported to the project of the issue, with its
	 * values, ignoring the query's project and prefill values.
	 */
	public function testCloneUsesValuesOfIssue() {
		$t_project_id = $this->createProject();
		$t_category_id = category_add( $t_project_id, 'clone category ' . rand( 1, 1000000 ) );
		$t_due_date = 1893456000;
		$t_issue_id = $this->createIssue( $t_project_id, array(
			'category_id' => $t_category_id,
			'view_state' => VS_PRIVATE,
			'severity' => MAJOR,
			'priority' => HIGH,
			'reproducibility' => 30,
			'eta' => 40,
			'build' => 'build 1',
			'platform' => 'platform 1',
			'os' => 'os 1',
			'os_build' => 'os build 1',
			'version' => '1.0',
			'target_version' => '2.0',
			'steps_to_reproduce' => 'steps 1',
			'additional_information' => 'info 1',
			'handler_id' => auth_get_current_user_id(),
			'due_date' => $t_due_date,
			'summary' => 'summary 1',
			'description' => 'description 1',
		) );
		$this->setTestConfig( 'bug_report_page_fields', array( 'tags' ) );
		$this->setTestConfig( 'default_bug_relationship_clone', BUG_DEPENDANT );
		$this->setTestConfig( 'tag_separator', ';' );
		$t_tag_ids = array(
			$this->createTag( 'tag-a-' . rand( 1, 1000000 ) ),
			$this->createTag( 'tag-b-' . rand( 1, 1000000 ) ),
		);
		foreach( $t_tag_ids as $t_tag_id ) {
			tag_bug_attach( $t_tag_id, $t_issue_id );
		}

		$t_result = $this->executeCommand( array(
			'clone_issue_id' => $t_issue_id,
			'project_id' => 1,
			'summary' => 'ignored summary',
			'severity' => MINOR,
		) );

		$this->assertSame( $t_project_id, $t_result['project_id'] );

		$t_defaults = $t_result['defaults'];
		$this->assertSame( 'summary 1', $t_defaults['summary'] );
		$this->assertSame( 'description 1', $t_defaults['description'] );
		$this->assertSame( $t_category_id, $t_defaults['category_id'] );
		$this->assertSame( VS_PRIVATE, $t_defaults['view_state'] );
		$this->assertSame( MAJOR, $t_defaults['severity'] );
		$this->assertSame( HIGH, $t_defaults['priority'] );
		$this->assertSame( 30, $t_defaults['reproducibility'] );
		$this->assertSame( 40, $t_defaults['eta'] );
		$this->assertSame( 'build 1', $t_defaults['build'] );
		$this->assertSame( 'platform 1', $t_defaults['platform'] );
		$this->assertSame( 'os 1', $t_defaults['os'] );
		$this->assertSame( 'os build 1', $t_defaults['os_build'] );
		$this->assertSame( '1.0', $t_defaults['product_version'] );
		$this->assertSame( '2.0', $t_defaults['target_version'] );
		$this->assertSame( 'steps 1', $t_defaults['steps_to_reproduce'] );
		$this->assertSame( 'info 1', $t_defaults['additional_info'] );
		$this->assertSame( auth_get_current_user_id(), $t_defaults['handler_id'] );
		$this->assertSame( 0, $t_defaults['profile_id'] );
		$this->assertSame( date( config_get( 'normal_date_format' ), $t_due_date ), $t_defaults['due_date'] );
		$this->assertSame( BUG_DEPENDANT, $t_defaults['relationship_type'] );

		$t_tag_names = array_map( 'tag_get_name', $t_tag_ids );
		$t_clone_tags = explode( ';', $t_defaults['tag_string'] );
		sort( $t_tag_names );
		sort( $t_clone_tags );
		$this->assertSame( $t_tag_names, $t_clone_tags );
	}

	/**
	 * Cloning an issue whose category is inherited from a parent project, or
	 * is a global one, keeps that category, and the project of the issue is
	 * the one reported to.
	 */
	public function testCloneKeepsInheritedCategory() {
		$t_parent_id = $this->createProject();
		$t_child_id = $this->createProject();
		project_hierarchy_add( $t_child_id, $t_parent_id, true );
		$t_parent_category_id = category_add( $t_parent_id, 'parent category ' . rand( 1, 1000000 ) );

		$t_inherited_issue_id = $this->createIssue( $t_child_id, array( 'category_id' => $t_parent_category_id ) );
		$t_global_issue_id = $this->createIssue( $t_child_id, array( 'category_id' => 1 ) );

		project_override( 1 );
		$t_result = $this->executeCommand( array( 'clone_issue_id' => $t_inherited_issue_id ) );
		$this->assertSame( $t_child_id, $t_result['project_id'] );
		$this->assertTrue( $t_result['project_changed'] );
		$this->assertSame( $t_parent_category_id, $t_result['defaults']['category_id'] );

		$t_result = $this->executeCommand( array( 'clone_issue_id' => $t_global_issue_id ) );
		$this->assertSame( $t_child_id, $t_result['project_id'] );
		$this->assertSame( 1, $t_result['defaults']['category_id'] );
	}

	/**
	 * The categories are those of the project the issue is reported to, with
	 * the category in the query selected, and are returned only when the
	 * field is shown.
	 */
	public function testCategoryList() {
		$t_project_id = $this->createProject();
		category_add( $t_project_id, 'enabled category' );
		$t_disabled_id = category_add( $t_project_id, 'disabled category' );
		category_update( $t_disabled_id, 'disabled category', NO_USER, CATEGORY_STATUS_DISABLED );
		category_cache_flush();

		$t_query = array( 'project_id' => $t_project_id );
		$t_result = $this->executeCommand( $t_query );
		$this->assertTrue( $t_result['show']['category'] );
		$this->assertSame(
			$this->prepared( $t_project_id, function() use ( $t_project_id ) {
				return prepare_category_list( 0, $t_project_id, /* enabled only */ true );
			} ),
			$t_result['configs']['category'] );

		# The category in the query is the selected one, even if disabled.
		category_cache_flush();
		$t_result = $this->executeCommand( $t_query + array( 'category_id' => $t_disabled_id ) );
		$this->assertSame( $t_disabled_id, $t_result['defaults']['category_id'] );
		$this->assertContains( $t_disabled_id, array_column( $t_result['configs']['category'], 'id' ) );

		$this->setTestConfig( 'bug_report_page_fields', array() );
		$this->assertArrayNotHasKey( 'category', $this->executeCommand( $t_query )['configs'] );
	}

	/**
	 * When a category is required, and there is only one, it is the default.
	 */
	public function testOnlyCategoryIsDefaultWhenRequired() {
		$t_project_id = $this->createProject();
		$t_query = array( 'project_id' => $t_project_id );

		$this->setTestConfig( 'allow_no_category', OFF );
		$t_result = $this->executeCommand( $t_query );
		$this->assertCount( 1, $t_result['configs']['category'], 'Only the global category is expected' );
		$this->assertSame( $t_result['configs']['category'][0]['id'], $t_result['defaults']['category_id'] );

		category_add( $t_project_id, 'second category' );
		$t_result = $this->executeCommand( $t_query );
		$this->assertCount( 2, $t_result['configs']['category'] );
		$this->assertSame( 0, $t_result['defaults']['category_id'] );

		# A category that is not required has no default.
		$this->setTestConfig( 'allow_no_category', ON );
		$t_result = $this->executeCommand( array( 'project_id' => $this->createProject() ) );
		$this->assertCount( 1, $t_result['configs']['category'] );
		$this->assertSame( 0, $t_result['defaults']['category_id'] );
	}

	/**
	 * A category that does not exist is rejected.
	 */
	public function testRejectsInvalidCategory() {
		$this->assertRejected( array( 'project_id' => 1, 'category_id' => 999999 ), ERROR_CATEGORY_NOT_FOUND );
	}

	/**
	 * The enumeration lists are those of the prepare API, and are returned
	 * only for the fields shown.
	 */
	public function testEnumLists() {
		$this->enableFieldDependencies();
		$t_enums = array( 'reproducibility', 'eta', 'severity', 'priority', 'resolution' );

		$this->setTestConfig( 'bug_report_page_fields', $t_enums );
		$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
		foreach( $t_enums as $t_enum ) {
			$this->assertSame( prepare_enum_list( $t_enum ), $t_configs[$t_enum], "List '$t_enum'" );
		}

		$this->setTestConfig( 'bug_report_page_fields', array( 'severity' ) );
		$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
		$this->assertArrayHasKey( 'severity', $t_configs );
		foreach( array_diff( $t_enums, array( 'severity' ) ) as $t_enum ) {
			$this->assertArrayNotHasKey( $t_enum, $t_configs, "List '$t_enum'" );
		}
	}

	/**
	 * The handlers and monitors are the users who have the thresholds of
	 * the project the issue is reported to, with the handler in the query
	 * selected, and are returned only when their fields are shown.
	 */
	public function testHandlerAndMonitorLists() {
		$t_reporter_id = $this->createUser( REPORTER );
		$t_project_id = $this->createProject();
		$t_query = array( 'project_id' => $t_project_id );

		$this->setTestConfig( 'bug_report_page_fields', array( 'handler', 'monitors' ) );
		$this->setTestConfig( 'handle_bug_threshold', DEVELOPER );
		$this->setTestConfig( 'monitor_bug_threshold', REPORTER );

		$t_configs = $this->executeCommand( $t_query )['configs'];
		$this->assertSame( prepare_user_list( NO_USER, $t_project_id, DEVELOPER ), $t_configs['handler'] );
		$this->assertSame( prepare_user_list( NO_USER, $t_project_id, REPORTER ), $t_configs['monitors'] );
		$this->assertNotContains( $t_reporter_id, array_column( $t_configs['handler'], 'id' ) );
		$this->assertContains( $t_reporter_id, array_column( $t_configs['monitors'], 'id' ) );

		$t_result = $this->executeCommand( $t_query + array( 'handler_id' => $t_reporter_id ) );
		$this->assertSame( $t_reporter_id, $t_result['defaults']['handler_id'] );
		$this->assertSame( prepare_user_list( $t_reporter_id, $t_project_id, DEVELOPER ), $t_result['configs']['handler'] );

		# The thresholds are those of the project.
		config_set( 'handle_bug_threshold', REPORTER, NO_USER, $t_project_id );
		$t_result = $this->executeCommand( $t_query );
		$this->assertContains( $t_reporter_id, array_column( $t_result['configs']['handler'], 'id' ) );

		$this->setTestConfig( 'bug_report_page_fields', array() );
		$t_configs = $this->executeCommand( $t_query )['configs'];
		$this->assertArrayNotHasKey( 'handler', $t_configs );
		$this->assertArrayNotHasKey( 'monitors', $t_configs );
	}

	/**
	 * The profiles of the user are listed, and the default profile of the
	 * user is the default one unless another is specified.
	 */
	public function testProfileList() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'platform', 'os', 'os_build' ) );
		$t_user_id = $this->loginAsReporter();
		$t_query = array( 'project_id' => 1 );

		$t_result = $this->executeCommand( $t_query );
		$this->assertFalse( $t_result['show']['profile_select'] );
		$this->assertArrayNotHasKey( 'profiles', $t_result['configs'] );
		$this->assertSame( 0, $t_result['defaults']['profile_id'] );

		$t_first_id = profile_create( $t_user_id, 'platform 1', 'os 1', 'build 1', 'description' );
		$t_second_id = profile_create( $t_user_id, 'platform 2', 'os 2', 'build 2', 'description' );
		try {
			$t_result = $this->executeCommand( $t_query );
			$t_profiles = $t_result['configs']['profiles'];
			$this->assertSame( array( $t_first_id, $t_second_id ), array_column( $t_profiles, 'id' ) );
			$this->assertSame(
				array(
					'id' => $t_first_id,
					'platform' => 'platform 1',
					'os' => 'os 1',
					'os_build' => 'build 1',
					'label' => 'platform 1 os 1 build 1',
				),
				$t_profiles[0] );
			$this->assertSame( 0, $t_result['defaults']['profile_id'] );

			user_pref_set_pref( $t_user_id, 'default_profile', $t_second_id );
			$t_result = $this->executeCommand( $t_query );
			$this->assertSame( $t_second_id, $t_result['defaults']['profile_id'] );

			$t_result = $this->executeCommand( $t_query + array( 'profile_id' => $t_first_id ) );
			$this->assertSame( $t_first_id, $t_result['defaults']['profile_id'] );
		} finally {
			user_pref_set_pref( $t_user_id, 'default_profile', 0 );
			profile_delete( $t_user_id, $t_first_id );
			profile_delete( $t_user_id, $t_second_id );
		}
	}

	/**
	 * The platform, OS and OS build lists are the values of the profiles of
	 * the user, and are returned only when free text is not allowed.
	 */
	public function testProfileFieldLists() {
		$this->setTestConfig( 'bug_report_page_fields', array( 'os' ) );
		$this->setTestConfig( 'allow_freetext_in_profile_fields', OFF );
		$t_user_id = $this->loginAsReporter();
		$t_profile_id = profile_create( $t_user_id, 'platform 1', 'os 1', 'build 1', 'description' );

		try {
			# The three fields are shown together, as long as any is enabled.
			$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
			$this->assertSame( array( array( 'name' => 'platform 1' ) ), $t_configs['platform'] );
			$this->assertSame( array( array( 'name' => 'os 1' ) ), $t_configs['os'] );
			$this->assertSame( array( array( 'name' => 'build 1' ) ), $t_configs['os_build'] );

			$this->setTestConfig( 'allow_freetext_in_profile_fields', ON );
			$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
			foreach( array( 'platform', 'os', 'os_build' ) as $t_field ) {
				$this->assertArrayNotHasKey( $t_field, $t_configs );
			}

			$this->setTestConfig( 'allow_freetext_in_profile_fields', OFF );
			$this->setTestConfig( 'bug_report_page_fields', array() );
			$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
			foreach( array( 'platform', 'os', 'os_build' ) as $t_field ) {
				$this->assertArrayNotHasKey( $t_field, $t_configs );
			}
		} finally {
			profile_delete( $t_user_id, $t_profile_id );
		}
	}

	/**
	 * The relationship types are returned only when cloning, with an entry
	 * for no relationship first.
	 */
	public function testRelationshipTypeList() {
		$t_issue_id = $this->createIssue( 1 );

		$t_configs = $this->executeCommand( array( 'project_id' => 1 ) )['configs'];
		$this->assertArrayNotHasKey( 'relationship_types', $t_configs );

		$t_configs = $this->executeCommand( array( 'clone_issue_id' => $t_issue_id ) )['configs'];
		$t_types = $t_configs['relationship_types'];
		$this->assertSame(
			array( 'id' => BUG_REL_NONE, 'name' => 'none', 'label' => '[' . lang_get( 'none' ) . ']' ),
			$t_types[0] );

		$t_ids = array_column( $t_types, 'id' );
		$this->assertNotContains( BUG_REL_ANY, $t_ids );
		$t_related = $t_types[array_search( BUG_RELATED, $t_ids )];
		$this->assertSame( 'related-to', $t_related['name'] );
		$this->assertSame( relationship_get_description_src_side( BUG_RELATED ), $t_related['label'] );
	}

	/**
	 * A new issue has no relationship, and no tags.
	 */
	public function testNewIssueHasNoCloneDefaults() {
		$t_result = $this->executeCommand( array( 'project_id' => 1 ) );

		$this->assertArrayNotHasKey( 'relationship_type', $t_result['defaults'] );
		$this->assertSame( '', $t_result['defaults']['tag_string'] );
	}

	/**
	 * Runs the command with the query.
	 *
	 * @param array $p_query The command query.
	 *
	 * @return array The command result.
	 */
	private function executeCommand( array $p_query ): array {
		$t_command = new \IssueAddPageCommand( array( 'query' => $p_query ) );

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
			$this->executeCommand( $p_query );
			$this->fail( 'ClientException expected' );
		} catch( ClientException $e ) {
			$this->assertSame( $p_error_code, $e->getCode() );
		}

		$this->assertSame( $t_override, project_override_get() );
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
	 * Enables the settings that fields of the report page depend on, so
	 * that whether they are shown depends only on the fields enabled.
	 */
	private function enableFieldDependencies(): void {
		$this->setTestConfig( 'enable_eta', ON );
		$this->setTestConfig( 'show_product_version', ON );
		$this->setTestConfig( 'enable_product_build', ON );
		$this->setTestConfig( 'enable_profiles', ON );
		$this->setTestConfig( 'allow_file_upload', ON );
		$this->setTestConfig( 'due_date_update_threshold', DEVELOPER );
	}

	/**
	 * Creates a user.
	 *
	 * @param int $p_access_level The access level of the user.
	 *
	 * @return int The user id.
	 */
	private function createUser( int $p_access_level ): int {
		$t_username = 'issue_add_page_' . rand( 1, 1000000 );
		user_create( $t_username, 'password', $t_username . '@localhost.localdomain', $p_access_level, false, true );
		$t_user_id = (int)user_get_id_by_name( $t_username );
		$this->user_ids[] = $t_user_id;

		return $t_user_id;
	}

	/**
	 * Runs a function with a project as the project override, as a command
	 * does while it runs.
	 *
	 * @param int      $p_project_id The project id.
	 * @param callable $p_function   The function.
	 *
	 * @return mixed The result of the function.
	 */
	private function prepared( int $p_project_id, callable $p_function ) {
		$t_previous = project_override( $p_project_id );
		try {
			return $p_function();
		} finally {
			project_override( $t_previous );
		}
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
	 * Creates a reporter in the projects, and logs in as the user.
	 *
	 * @return int The user id.
	 */
	private function loginAsReporter(): int {
		$t_user_id = $this->createUser( REPORTER );

		$this->assertTrue( auth_attempt_script_login( user_get_username( $t_user_id ), 'password' ), 'Login as reporter failed' );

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
			'Test project for IssueAddPageCommand.',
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
		$t_issue->description = 'Issue used by IssueAddPageCommand tests.';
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
		$t_tag_id = (int)tag_create( $p_name, auth_get_current_user_id() );
		$this->tag_ids[] = $t_tag_id;

		return $t_tag_id;
	}

	/**
	 * Creates a text custom field linked to the test project 1.
	 *
	 * @param string $p_name          The name suffix.
	 * @param int    $p_access_level  The access level required to write.
	 * @param bool   $p_display       Whether it is displayed on the report page.
	 * @param bool   $p_require       Whether it is required on the report page.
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
			'require_report' => $p_require,
			'require_update' => false,
			'display_report' => $p_display,
			'display_update' => true,
			'display_resolved' => false,
			'display_closed' => false,
			'filter_by' => false,
		) );
		custom_field_link( $t_field_id, 1 );

		return $t_field_id;
	}

	/**
	 * Gets the ids of the custom fields in a command result.
	 *
	 * @param array $p_result The command result.
	 *
	 * @return int[] The custom field ids.
	 */
	private function getCustomFieldIds( array $p_result ): array {
		return array_map( 'intval', array_column( $p_result['configs']['custom_fields'], 'id' ) );
	}
}
