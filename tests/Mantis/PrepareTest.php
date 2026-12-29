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
 * MantisBT Prepare API test cases
 *
 * @package    Tests
 * @subpackage Prepare
 * @copyright Copyright 2019  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;
use MantisEnum;

/**
 * MantisBT Prepare API test cases
 */
class PrepareTest extends MantisCoreBase {
	const EMAIL = 'test@example.com';

	/**
	 * Tests prepare_mailto_url()
	 *
	 * @dataProvider providerMailTo
	 * @param array $p_in  Input.
	 * @param string $p_out Expected output.
	 * @return void
	 */
	public function testMailTo( $p_in, $p_out ) {
		$t_result = call_user_func_array( 'prepare_mailto_url', $p_in );
		$this->assertEquals( $p_out, $t_result );
	}

	/**
	 * Data provider for prepare_mailto_url() test
	 * @return array
	 */
	public static function providerMailTo() {
		$t_test_data = array(
			'Basic' => array( array( self::EMAIL, ''), 'mailto:' . self::EMAIL ),
			'Subject' => array( array( self::EMAIL, 'subject'), 'mailto:' . self::EMAIL . '?subject=subject' ),
			'SubjectWithSpace' => array( array( self::EMAIL, 'message subject'), 'mailto:' . self::EMAIL . '?subject=message%20subject' ),
			'SubjectWithQuestionAmp' => array( array( self::EMAIL, 'message?subject&matter'), 'mailto:' . self::EMAIL . '?subject=message%3Fsubject%26matter' ),
		);

		return $t_test_data;
	}

	/**
	 * Tests prepare_email_link()
	 *
	 * @dataProvider providerEmailLink
	 * @param array $p_in  Input.
	 * @param string $p_out Expected output.
	 * @return void
	 */
	public function testEmailLink( $p_param, $p_access_level, $p_out ) {
		# Make sure we have a DB connection and a logged-in user
		$this->dbConnect();
		$this->login();

		# Set threshold
		$t_config = 'show_user_email_threshold';
		config_set_cache( $t_config, $p_access_level, CONFIG_TYPE_INT );

		$t_result = call_user_func_array( 'prepare_email_link', $p_param );
		$this->assertEquals( $p_out, $t_result );
	}

	/**
	 * Data provider for prepare_email_link() test.
	 * No need to test 'subject' param, logic is already covered by testMailTo.
	 * @see testEmailLink
	 * @return array
	 */
	public static function providerEmailLink() {
		$t_email = self::EMAIL;
		$t_text = 'Link Text';
		$t_tooltip = 'Tooltip';
		$t_button_classes = 'class="noprint blue zoom-130"';
		$t_button_text = icon_get( 'fa-envelope-o', 'bigger-115' ) . '&nbsp;' . $t_text;

		$t_test_data = array(
			'Basic' => array(
				array( $t_email, $t_text, '', '', false ),
				ANYBODY,
				"<a href=\"mailto:$t_email\">$t_text</a>"
			),
			'Basic, cannot see e-mails' => array(
				array( $t_email, $t_text, '', '', false ),
				NOBODY,
				$t_text
			),
			'With tooltip' => array(
				array( $t_email, $t_text, '', $t_tooltip, false ),
				ANYBODY,
				"<a href=\"mailto:$t_email\" title=\"$t_tooltip\">$t_text</a>"
			),
			'With tooltip, cannot see e-mails' => array(
				array( $t_email, $t_text, '', $t_tooltip, false ),
				NOBODY,
				"<a title=\"$t_tooltip\">$t_text</a>"
			),
			'With tooltip identical to text' => array(
				array( $t_email, $t_text, '', $t_text, false ),
				ANYBODY,
				"<a href=\"mailto:$t_email\">$t_text</a>"
			),
			'With tooltip identical to text, cannot see e-mails' => array(
				array( $t_email, $t_text, '', $t_text, false ),
				NOBODY,
				$t_text
			),

			'Button' => array(
				array( $t_email, $t_text, '', '', true ),
				ANYBODY,
				"<a href=\"mailto:$t_email\" $t_button_classes>$t_button_text</a>"
			),
			'Button, cannot see e-mails' => array(
				array( $t_email, $t_text, '', '', true ),
				NOBODY,
				$t_text
			),
			'Button with tooltip' => array(
				array( $t_email, $t_text, '', $t_tooltip, true ),
				ANYBODY,
				"<a href=\"mailto:$t_email\" title=\"$t_tooltip\" $t_button_classes>$t_button_text</a>"
			),
			'Button with tooltip, cannot see e-mails' => array(
				array( $t_email, $t_text, '', $t_tooltip, true ),
				NOBODY,
				"<a title=\"$t_tooltip\">$t_text</a>"
			),
			'Button with tooltip identical to text' => array(
				array( $t_email, $t_text, '', $t_text, true ),
				ANYBODY,
				"<a href=\"mailto:$t_email\" $t_button_classes>$t_button_text</a>"
			),
			'Button with tooltip identical to text, cannot see e-mails' => array(
				array( $t_email, $t_text, '', $t_text, true ),
				NOBODY,
				$t_text
			),
		);

		return $t_test_data;
	}

	/**
	 * @var int[] Projects created by the test, to delete.
	 */
	private $project_ids = array();

	/**
	 * @var int[] Users created by the test, to delete.
	 */
	private $user_ids = array();

	/**
	 * @var array Original values of the configs set by the test, keyed by
	 *            config name. A value of false means not set.
	 */
	private $config_backup = array();

	/**
	 * Deletes the fixtures created by the test.
	 */
	protected function tearDown(): void {
		if( $this->project_ids || $this->user_ids ) {
			self::login();
			project_override( null );
			foreach( $this->user_ids as $t_user_id ) {
				user_delete( $t_user_id );
			}
			foreach( $this->project_ids as $t_project_id ) {
				project_delete( $t_project_id );
			}
			$this->clearProjectCaches();
		}
		foreach( $this->config_backup as $t_config => $t_value ) {
			$this->restoreConfig( $t_config, $t_value );
		}
		$this->project_ids = array();
		$this->user_ids = array();
		$this->config_backup = array();

		parent::tearDown();
	}

	/**
	 * Creates a project that inherits the global categories and versions,
	 * after clearing the caches that would not know about it.
	 *
	 * @return int The project id.
	 */
	private function createProject(): int {
		self::login();
		$t_project_id = project_create( __CLASS__ . ' ' . rand( 1, 1000000 ), '', 30 );
		$this->project_ids[] = $t_project_id;

		$this->clearProjectCaches();

		return $t_project_id;
	}

	/**
	 * Clears the caches that depend on the projects that exist.
	 */
	private function clearProjectCaches(): void {
		foreach( array( 'hierarchy', 'inheritance' ) as $t_cache ) {
			foreach( array( '', '_enabled', '_all' ) as $t_suffix ) {
				$GLOBALS['g_cache_project_' . $t_cache . $t_suffix] = null;
			}
		}
		$GLOBALS['g_user_accessible_projects_cache'] = null;
		$GLOBALS['g_user_accessible_subprojects_cache'] = null;
		category_cache_flush();
		version_cache_clear();
	}

	/**
	 * Creates a user with the access level.
	 *
	 * @param int    $p_access_level The access level.
	 * @param string $p_realname     The real name of the user.
	 * @param bool   $p_enabled      Whether the user is enabled.
	 *
	 * @return int The user id.
	 */
	private function createUser( int $p_access_level, string $p_realname = '', bool $p_enabled = true ): int {
		$t_username = 'prepare_' . rand( 1, 1000000 );
		user_create( $t_username, 'password', $t_username . '@localhost.localdomain', $p_access_level, false, $p_enabled, $p_realname );
		$t_user_id = (int)user_get_id_by_name( $t_username );
		$this->user_ids[] = $t_user_id;

		return $t_user_id;
	}

	/**
	 * Sets a configuration for the test.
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
	 * Tests prepare_category_list() lists the categories of the project and
	 * the global ones, with the project name in the label only for the
	 * categories that are not of the current project.
	 */
	public function testPrepareCategoryList() {
		$t_project_id = $this->createProject();
		$t_category_id = category_add( $t_project_id, 'project category' );

		project_override( $t_project_id );
		try {
			$t_list = prepare_category_list( 0, $t_project_id );
		} finally {
			project_override( null );
		}

		$this->assertSame( array( 1, $t_category_id ), $this->sorted( array_column( $t_list, 'id' ) ) );
		$t_ids = array_column( $t_list, 'id' );

		$this->assertSame(
			array( 'id' => $t_category_id, 'name' => 'project category', 'label' => 'project category', 'enabled' => true ),
			$t_list[array_search( $t_category_id, $t_ids )] );

		$t_global = $t_list[array_search( 1, $t_ids )];
		$this->assertSame( category_get_name( 1 ), $t_global['name'] );
		$this->assertSame( '[' . project_get_name( ALL_PROJECTS ) . '] ' . $t_global['name'], $t_global['label'] );

		# The categories of the project are never labelled with its name,
		# whichever the current project is.
		category_cache_flush();
		$t_list = prepare_category_list( 0, $t_project_id );
		$t_ids = array_column( $t_list, 'id' );
		$this->assertSame( 'project category', $t_list[array_search( $t_category_id, $t_ids )]['label'] );
	}

	/**
	 * Tests prepare_category_list() excludes the disabled categories on
	 * request, but includes the selected one even if disabled or of another project.
	 */
	public function testPrepareCategoryListDisabledAndSelected() {
		$t_project_id = $this->createProject();
		$t_other_project_id = $this->createProject();
		$t_enabled_id = category_add( $t_project_id, 'enabled' );
		$t_disabled_id = category_add( $t_project_id, 'disabled' );
		category_update( $t_disabled_id, 'disabled', NO_USER, CATEGORY_STATUS_DISABLED );
		$t_foreign_id = category_add( $t_other_project_id, 'foreign' );
		category_cache_flush();

		$t_list = prepare_category_list( 0, $t_project_id, /* enabled only */ true );
		$this->assertSame( array( 1, $t_enabled_id ), $this->sorted( array_column( $t_list, 'id' ) ) );

		category_cache_flush();
		$t_list = prepare_category_list( 0, $t_project_id, /* enabled only */ false );
		$this->assertSame( array( 1, $t_enabled_id, $t_disabled_id ), $this->sorted( array_column( $t_list, 'id' ) ) );
		$t_disabled = $t_list[array_search( $t_disabled_id, array_column( $t_list, 'id' ) )];
		$this->assertFalse( $t_disabled['enabled'] );

		category_cache_flush();
		$t_list = prepare_category_list( $t_disabled_id, $t_project_id, true );
		$this->assertContains( $t_disabled_id, array_column( $t_list, 'id' ) );

		category_cache_flush();
		$t_list = prepare_category_list( $t_foreign_id, $t_project_id, true );
		$t_foreign = $t_list[array_search( $t_foreign_id, array_column( $t_list, 'id' ) )];
		$this->assertSame( '[' . project_get_name( $t_other_project_id ) . '] foreign', $t_foreign['label'] );
		$this->assertCount( 3, $t_list );
	}

	/**
	 * Tests prepare_category_list() lists the categories of the project
	 * first, by name regardless of case, and then the others by project.
	 */
	public function testPrepareCategoryListOrder() {
		$t_project_id = $this->createProject();
		category_add( $t_project_id, 'banana' );
		category_add( $t_project_id, 'Apple' );
		category_add( $t_project_id, 'cherry' );

		project_override( $t_project_id );
		try {
			$t_names = array_column( prepare_category_list( 0, $t_project_id ), 'name' );
		} finally {
			project_override( null );
		}

		$this->assertSame( array( 'Apple', 'banana', 'cherry', category_get_name( 1 ) ), $t_names );
	}

	/**
	 * Tests prepare_category_list() includes the categories of the parent
	 * project, labelled with its name, unless categories are not inherited.
	 */
	public function testPrepareCategoryListInheritsFromParentProject() {
		$t_parent_id = $this->createProject();
		$t_child_id = $this->createProject();
		project_hierarchy_add( $t_child_id, $t_parent_id, true );
		$t_parent_category_id = category_add( $t_parent_id, 'parent category' );
		$t_child_category_id = category_add( $t_child_id, 'child category' );
		$this->clearProjectCaches();

		project_override( $t_child_id );
		try {
			$t_list = prepare_category_list( 0, $t_child_id );
			$t_ids = array_column( $t_list, 'id' );
			$this->assertContains( $t_parent_category_id, $t_ids );
			$this->assertContains( $t_child_category_id, $t_ids );
			$t_parent = $t_list[array_search( $t_parent_category_id, $t_ids )];
			$this->assertSame( 'parent category', $t_parent['name'] );
			$this->assertSame( '[' . project_get_name( $t_parent_id ) . '] parent category', $t_parent['label'] );
			$t_child = $t_list[array_search( $t_child_category_id, $t_ids )];
			$this->assertSame( 'child category', $t_child['label'] );

			$this->setTestConfig( 'subprojects_inherit_categories', OFF );
			$this->clearProjectCaches();
			$t_ids = array_column( prepare_category_list( 0, $t_child_id ), 'id' );
			$this->assertNotContains( $t_parent_category_id, $t_ids );
			$this->assertContains( $t_child_category_id, $t_ids );
		} finally {
			project_override( null );
		}
	}

	/**
	 * Tests prepare_category_list() uses the current project when none is
	 * specified, and rejects a selected category that does not exist.
	 */
	public function testPrepareCategoryListDefaultProjectAndMissingCategory() {
		$t_project_id = $this->createProject();
		$t_category_id = category_add( $t_project_id, 'current project category' );

		project_override( $t_project_id );
		try {
			$this->assertContains( $t_category_id, array_column( prepare_category_list(), 'id' ) );

			$this->expectException( ClientException::class );
			$this->expectExceptionCode( ERROR_CATEGORY_NOT_FOUND );
			prepare_category_list( 999999 );
		} finally {
			project_override( null );
		}
	}

	/**
	 * Tests prepare_enum_list() returns the id, name and localized label of
	 * each value of the enumeration, in order.
	 */
	public function testPrepareEnumList() {
		$t_list = prepare_enum_list( 'severity' );

		$t_enum_string = config_get( 'severity_enum_string' );
		$this->assertSame( MantisEnum::getValues( $t_enum_string ), array_column( $t_list, 'id' ) );

		foreach( $t_list as $t_entry ) {
			$this->assertSame( array( 'id', 'name', 'label' ), array_keys( $t_entry ) );
			$this->assertIsInt( $t_entry['id'] );
		}

		$t_minor = $t_list[array_search( MINOR, array_column( $t_list, 'id' ) )];
		$this->assertSame( 'minor', $t_minor['name'] );
		$this->assertSame(
			MantisEnum::getLocalizedLabel( $t_enum_string, lang_get( 'severity_enum_string' ), MINOR ),
			$t_minor['label'] );
	}

	/**
	 * Tests prepare_enum_list() follows the configuration of the
	 * enumeration, whichever it is.
	 */
	public function testPrepareEnumListFollowsConfig() {
		$this->setTestConfig( 'severity_enum_string', '10:low,20:high' );

		$t_list = prepare_enum_list( 'severity' );
		$this->assertSame( array( 10, 20 ), array_column( $t_list, 'id' ) );
		$this->assertSame( array( 'low', 'high' ), array_column( $t_list, 'name' ) );
		foreach( $t_list as $t_entry ) {
			$this->assertSame(
				MantisEnum::getLocalizedLabel( '10:low,20:high', lang_get( 'severity_enum_string' ), $t_entry['id'] ),
				$t_entry['label'] );
		}

		$t_status = prepare_enum_list( 'status' );
		$this->assertContains( NEW_, array_column( $t_status, 'id' ) );
		$this->assertContains( CLOSED, array_column( $t_status, 'id' ) );
		$this->assertContains( 'new', array_column( $t_status, 'name' ) );
	}

	/**
	 * Tests prepare_status_list() lists the statuses that the workflow allows
	 * and the user has the access level to set, with the current status.
	 */
	public function testPrepareStatusList() {
		$t_project_id = $this->createProject();
		$t_user_id = $this->createUser( UPDATER );
		$this->setTestConfig( 'status_enum_workflow', array(
			ACKNOWLEDGED => '50:assigned,20:feedback,80:resolved',
		) );
		$this->setTestConfig( 'set_status_threshold', array( RESOLVED => DEVELOPER ) );
		$this->setTestConfig( 'update_bug_status_threshold', UPDATER );

		$t_list = prepare_status_list( ACKNOWLEDGED, false, $t_project_id );
		$this->assertSame( array( ASSIGNED, FEEDBACK, RESOLVED, ACKNOWLEDGED ), array_column( $t_list, 'id' ) );
		$this->assertSame(
			array( 'id' => FEEDBACK, 'name' => 'feedback', 'label' => get_enum_element( 'status', FEEDBACK ) ),
			$t_list[1] );

		$this->assertTrue( auth_attempt_script_login( user_get_username( $t_user_id ), 'password' ) );
		$t_list = prepare_status_list( ACKNOWLEDGED, false, $t_project_id );
		$this->assertSame( array( ASSIGNED, FEEDBACK, ACKNOWLEDGED ), array_column( $t_list, 'id' ) );
	}

	/**
	 * Tests prepare_status_list() adds the closed status on request, but only
	 * for an issue that is resolved.
	 */
	public function testPrepareStatusListAllowClose() {
		$t_project_id = $this->createProject();
		$t_user_id = $this->createUser( REPORTER );
		$this->setTestConfig( 'status_enum_workflow', array() );
		$this->setTestConfig( 'set_status_threshold', array() );
		$this->setTestConfig( 'bug_submit_status', NEW_ );
		$this->setTestConfig( 'report_bug_threshold', UPDATER );
		$this->setTestConfig( 'update_bug_status_threshold', DEVELOPER );
		$this->assertTrue( auth_attempt_script_login( user_get_username( $t_user_id ), 'password' ) );

		$t_cases = array(
			array( RESOLVED, false, array( RESOLVED ) ),
			array( RESOLVED, true, array( RESOLVED, CLOSED ) ),
			array( ASSIGNED, true, array( ASSIGNED ) ),
		);
		foreach( $t_cases as list( $t_status, $t_allow_close, $t_expected ) ) {
			$t_list = prepare_status_list( $t_status, $t_allow_close, $t_project_id );
			$this->assertSame( $t_expected, array_column( $t_list, 'id' ) );
		}
	}

	/**
	 * Tests prepare_status_list() uses the statuses of the project, which is
	 * the current one by default.
	 */
	public function testPrepareStatusListFollowsProject() {
		$t_project_id = $this->createProject();
		config_set( 'status_enum_string', '10:new,15:triaged,90:closed', NO_USER, $t_project_id );
		config_set( 'status_enum_workflow', array(), NO_USER, $t_project_id );

		$t_names = array_column( prepare_status_list( NEW_, false, $t_project_id ), 'name' );
		$this->assertSame( array( 'new', 'triaged', 'closed' ), $t_names );

		project_override( $t_project_id );
		try {
			$this->assertSame( $t_names, array_column( prepare_status_list( NEW_ ), 'name' ) );
		} finally {
			project_override( null );
		}
	}

	/**
	 * Tests prepare_version_list() filters by released state and excludes
	 * obsolete versions unless they are selected.
	 */
	public function testPrepareVersionList() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'released', VERSION_RELEASED );
		version_add( $t_project_id, 'future', VERSION_FUTURE );
		version_add( $t_project_id, 'obsolete', VERSION_RELEASED, '', null, true );

		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( prepare_version_list( '', $t_project_id ) ) );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( prepare_version_list( '', $t_project_id, VERSION_ALL ) ) );
		$this->assertSame( array( 'released' ), $this->sortedNames( prepare_version_list( '', $t_project_id, VERSION_RELEASED ) ) );
		$this->assertSame( array( 'future' ), $this->sortedNames( prepare_version_list( '', $t_project_id, VERSION_FUTURE ) ) );

		# The selected version is included, even if obsolete or not in the filtered list.
		$this->assertSame( array( 'obsolete', 'released' ),
			$this->sortedNames( prepare_version_list( 'obsolete', $t_project_id, VERSION_RELEASED ) ) );
		$this->assertSame( array( 'future', 'released' ),
			$this->sortedNames( prepare_version_list( 'future', $t_project_id, VERSION_RELEASED ) ) );

		# A list of selected versions, as used by filters, adds nothing.
		$this->assertSame( array( 'future', 'released' ),
			$this->sortedNames( prepare_version_list( array( 'obsolete' ), $t_project_id ) ) );

		$t_entry = prepare_version_list( 'released', $t_project_id, VERSION_RELEASED )[0];
		$this->assertSame( array( 'id', 'name', 'label' ), array_keys( $t_entry ) );
		$this->assertSame( (int)version_get_id( 'released', $t_project_id ), $t_entry['id'] );
	}

	/**
	 * Tests prepare_version_list() lists the version selected once, even
	 * when it is already in the list.
	 */
	public function testPrepareVersionListSelectedVersionIsListedOnce() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'released', VERSION_RELEASED );
		version_add( $t_project_id, 'future', VERSION_FUTURE );

		$t_list = prepare_version_list( 'released', $t_project_id );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_list ) );

		$t_list = prepare_version_list( 'released', $t_project_id, VERSION_RELEASED );
		$this->assertSame( array( 'released' ), $this->sortedNames( $t_list ) );

		# A selected version that does not exist is not listed.
		$t_list = prepare_version_list( 'missing', $t_project_id );
		$this->assertSame( array( 'future', 'released' ), $this->sortedNames( $t_list ) );
	}

	/**
	 * Tests prepare_version_list() labels a version as prepare_version_string()
	 * does, which includes its date for users who can see it.
	 */
	public function testPrepareVersionListLabel() {
		$t_project_id = $this->createProject();
		$t_date = mktime( 12, 0, 0, 3, 4, 2020 );
		$t_version_id = version_add( $t_project_id, 'dated', VERSION_RELEASED, '', $t_date );
		$this->setTestConfig( 'max_dropdown_length', 0 );

		$this->setTestConfig( 'show_version_dates_threshold', NOBODY );
		$this->assertSame( 'dated', prepare_version_list( '', $t_project_id )[0]['label'] );

		$this->setTestConfig( 'show_version_dates_threshold', ANYBODY );
		$t_label = prepare_version_list( '', $t_project_id )[0]['label'];
		$this->assertSame( prepare_version_string( $t_project_id, $t_version_id, false ), $t_label );
		$this->assertStringContainsString( date( config_get( 'short_date_format' ), $t_date ), $t_label );
	}

	/**
	 * Tests prepare_version_list() uses the current project by default, lists
	 * a version of each project once, and includes the project name when
	 * there are several projects.
	 */
	public function testPrepareVersionListProjects() {
		$t_project_id = $this->createProject();
		$t_other_project_id = $this->createProject();
		version_add( $t_project_id, 'shared', VERSION_RELEASED );
		version_add( $t_other_project_id, 'shared', VERSION_RELEASED );
		version_add( $t_other_project_id, 'other', VERSION_RELEASED );
		$this->setTestConfig( 'max_dropdown_length', 0 );

		project_override( $t_project_id );
		try {
			$this->assertSame( array( 'shared' ), $this->sortedNames( prepare_version_list() ) );
		} finally {
			project_override( null );
		}

		$t_list = prepare_version_list( '', array( $t_project_id, $t_other_project_id ) );
		$this->assertSame( array( 'other', 'shared' ), $this->sortedNames( $t_list ) );

		$t_other = $t_list[array_search( 'other', array_column( $t_list, 'name' ) )];
		$this->assertStringContainsString( project_get_name( $t_other_project_id ), $t_other['label'] );
	}

	/**
	 * Tests prepare_version_list() shortens the label to the maximum length
	 * of dropdowns, but not the name.
	 */
	public function testPrepareVersionListShortensLabel() {
		$t_project_id = $this->createProject();
		$t_name = 'a-very-long-version-name-for-the-dropdown';
		version_add( $t_project_id, $t_name, VERSION_RELEASED );

		$this->setTestConfig( 'max_dropdown_length', 20 );
		$t_entry = prepare_version_list( '', $t_project_id )[0];
		$this->assertSame( $t_name, $t_entry['name'] );
		$this->assertLessThanOrEqual( 20, mb_strlen( $t_entry['label'] ) );
		$this->assertSame( string_shorten( $t_name, 20 ), $t_entry['label'] );

		$this->setTestConfig( 'max_dropdown_length', 0 );
		$this->assertSame( $t_name, prepare_version_list( '', $t_project_id )[0]['label'] );
	}

	/**
	 * Tests prepare_user_list() lists the users with the access level, sorted
	 * by name, with their id, username and display name.
	 */
	public function testPrepareUserList() {
		$t_project_id = $this->createProject();
		$t_reporter_id = $this->createUser( REPORTER );
		$t_developer_id = $this->createUser( DEVELOPER, 'Zed Developer' );
		$t_updater_id = $this->createUser( UPDATER );

		$t_ids = array_column( prepare_user_list( NO_USER, $t_project_id, DEVELOPER ), 'id' );
		$this->assertContains( $t_developer_id, $t_ids );
		$this->assertNotContains( $t_updater_id, $t_ids );
		$this->assertNotContains( $t_reporter_id, $t_ids );

		$t_ids = array_column( prepare_user_list( NO_USER, $t_project_id, UPDATER ), 'id' );
		$this->assertContains( $t_updater_id, $t_ids );
		$this->assertContains( $t_developer_id, $t_ids );
		$this->assertNotContains( $t_reporter_id, $t_ids );

		$t_list = prepare_user_list( NO_USER, $t_project_id, REPORTER );
		$t_ids = array_column( $t_list, 'id' );
		$t_developer = $t_list[array_search( $t_developer_id, $t_ids )];
		$this->assertSame( array( 'id', 'name', 'label' ), array_keys( $t_developer ) );
		$this->assertSame( user_get_username( $t_developer_id ), $t_developer['name'] );
		$this->assertSame( user_get_expanded_name_from_row( user_cache_row( $t_developer_id ) ), $t_developer['label'] );

		$t_sorted = array();
		foreach( $t_ids as $t_id ) {
			$t_sorted[] = user_get_name_for_sorting_from_row( user_cache_row( $t_id ) );
		}
		$t_expected = $t_sorted;
		sort( $t_expected, SORT_STRING );
		$this->assertSame( $t_expected, $t_sorted );
	}

	/**
	 * Tests prepare_user_list() labels users with their real name and
	 * username when real names are shown, and with the username otherwise.
	 */
	public function testPrepareUserListDisplayName() {
		$t_project_id = $this->createProject();
		$t_user_id = $this->createUser( DEVELOPER, 'Zed Developer' );
		$t_username = user_get_username( $t_user_id );

		$this->setTestConfig( 'show_realname', ON );
		$t_list = prepare_user_list( NO_USER, $t_project_id, DEVELOPER );
		$t_entry = $t_list[array_search( $t_user_id, array_column( $t_list, 'id' ) )];
		$this->assertSame( 'Zed Developer (' . $t_username . ')', $t_entry['label'] );
		$this->assertSame( $t_username, $t_entry['name'] );

		$this->setTestConfig( 'show_realname', OFF );
		$t_list = prepare_user_list( NO_USER, $t_project_id, DEVELOPER );
		$t_entry = $t_list[array_search( $t_user_id, array_column( $t_list, 'id' ) )];
		$this->assertSame( $t_username, $t_entry['label'] );
	}

	/**
	 * Tests prepare_user_list() lists only the users who are members of a
	 * private project, or have the access level to see all of them.
	 */
	public function testPrepareUserListPrivateProject() {
		$t_project_id = $this->createProject();
		project_update( $t_project_id, project_get_name( $t_project_id ), '', 30, VS_PRIVATE, '', true, true );
		$t_member_id = $this->createUser( REPORTER );
		$t_other_id = $this->createUser( REPORTER );
		project_add_user( $t_project_id, $t_member_id, REPORTER );
		$this->clearProjectCaches();

		$t_ids = array_column( prepare_user_list( NO_USER, $t_project_id, REPORTER ), 'id' );
		$this->assertContains( $t_member_id, $t_ids );
		$this->assertNotContains( $t_other_id, $t_ids );
	}

	/**
	 * Tests prepare_user_list() excludes disabled users, unless selected.
	 */
	public function testPrepareUserListDisabledUser() {
		$t_project_id = $this->createProject();
		$t_disabled_id = $this->createUser( DEVELOPER, '', false );
		$t_enabled_id = $this->createUser( DEVELOPER );

		$t_ids = array_column( prepare_user_list( NO_USER, $t_project_id, DEVELOPER ), 'id' );
		$this->assertContains( $t_enabled_id, $t_ids );
		$this->assertNotContains( $t_disabled_id, $t_ids );

		$t_ids = array_column( prepare_user_list( $t_disabled_id, $t_project_id, DEVELOPER ), 'id' );
		$this->assertContains( $t_disabled_id, $t_ids );
	}

	/**
	 * Tests prepare_user_list() adds a selected user who is not in the list,
	 * but not for no user or a list of users, and uses the current project by default.
	 */
	public function testPrepareUserListSelectedUser() {
		$t_project_id = $this->createProject();
		$t_reporter_id = $this->createUser( REPORTER );

		$t_ids = array_column( prepare_user_list( NO_USER, $t_project_id, DEVELOPER ), 'id' );
		$this->assertNotContains( $t_reporter_id, $t_ids );

		$t_ids = array_column( prepare_user_list( $t_reporter_id, $t_project_id, DEVELOPER ), 'id' );
		$this->assertContains( $t_reporter_id, $t_ids );

		$t_ids = array_column( prepare_user_list( array( $t_reporter_id ), $t_project_id, DEVELOPER ), 'id' );
		$this->assertNotContains( $t_reporter_id, $t_ids );

		# A user that does not exist is listed with a dummy name.
		$t_list = prepare_user_list( 999999, $t_project_id, DEVELOPER );
		$t_missing = $t_list[array_search( 999999, array_column( $t_list, 'id' ) )];
		$this->assertSame( user_get_name( 999999 ), $t_missing['name'] );

		project_override( $t_project_id );
		try {
			$t_ids = array_column( prepare_user_list( NO_USER, null, REPORTER ), 'id' );
		} finally {
			project_override( null );
		}
		$this->assertContains( $t_reporter_id, $t_ids );
	}

	/**
	 * Tests prepare_user_list() for all projects lists the users of the
	 * projects the user can access once.
	 */
	public function testPrepareUserListAllProjects() {
		$t_reporter_id = $this->createUser( REPORTER );
		self::login();

		$t_ids = array_column( prepare_user_list( NO_USER, ALL_PROJECTS, REPORTER ), 'id' );
		$this->assertContains( $t_reporter_id, $t_ids );
		$this->assertSame( array_unique( $t_ids ), $t_ids );
	}

	/**
	 * Tests prepare_profile_field_list() returns the values the user has in
	 * their profiles, without duplicates.
	 */
	public function testPrepareProfileFieldList() {
		$t_user_id = $this->createUser( REPORTER );
		$t_first_id = profile_create( $t_user_id, 'platform 1', 'os 1', 'build 1', '' );
		$t_second_id = profile_create( $t_user_id, 'platform 1', 'os 2', 'build 2', '' );

		$this->assertSame( array( array( 'name' => 'platform 1' ) ), prepare_profile_field_list( 'platform', $t_user_id ) );
		$this->assertSame(
			array( array( 'name' => 'os 1' ), array( 'name' => 'os 2' ) ),
			prepare_profile_field_list( 'os', $t_user_id ) );
		$this->assertSame(
			array( array( 'name' => 'build 1' ), array( 'name' => 'build 2' ) ),
			prepare_profile_field_list( 'os_build', $t_user_id ) );

		$t_other_user_id = $this->createUser( REPORTER );
		$this->assertSame( array(), prepare_profile_field_list( 'platform', $t_other_user_id ) );
	}

	/**
	 * Tests prepare_profile_field_list() lists each value once, sorted.
	 */
	public function testPrepareProfileFieldListIsSortedAndDistinct() {
		$t_user_id = $this->createUser( REPORTER );
		profile_create( $t_user_id, 'banana', 'os', 'build', '' );
		profile_create( $t_user_id, 'apple', 'os', 'build', '' );
		profile_create( $t_user_id, 'banana', 'os', 'other build', '' );

		$this->assertSame(
			array( array( 'name' => 'apple' ), array( 'name' => 'banana' ) ),
			prepare_profile_field_list( 'platform', $t_user_id ) );
		$this->assertSame( array( array( 'name' => 'os' ) ), prepare_profile_field_list( 'os', $t_user_id ) );
		$this->assertSame(
			array( array( 'name' => 'build' ), array( 'name' => 'other build' ) ),
			prepare_profile_field_list( 'os_build', $t_user_id ) );
	}

	/**
	 * Tests prepare_tag_list() lists the tags by name, without the ones of
	 * the issue if specified.
	 */
	public function testPrepareTagList() {
		self::login();
		$t_suffix = rand( 1, 1000000 );
		$t_second = array( 'name' => 'tag-b-' . $t_suffix, 'description' => 'second <tag>' );
		$t_first = array( 'name' => 'tag-a-' . $t_suffix, 'description' => '' );
		$t_issue = new \BugData();
		$t_issue->project_id = 1;
		$t_issue->category_id = 1;
		$t_issue->summary = 'PrepareTest tags';
		$t_issue->description = 'PrepareTest tags';
		$t_issue_id = $t_issue->create();

		try {
			$t_second = array( 'id' => (int)tag_create( $t_second['name'], null, $t_second['description'] ) ) + $t_second;
			$t_first = array( 'id' => (int)tag_create( $t_first['name'], null, $t_first['description'] ) ) + $t_first;
			tag_bug_attach( $t_first['id'], $t_issue_id );

			$t_is_ours = function( $p_tag ) use ( $t_first, $t_second ) {
				return in_array( $p_tag['id'], array( $t_first['id'], $t_second['id'] ), true );
			};
			$this->assertSame(
				array( $t_first, $t_second ),
				array_values( array_filter( prepare_tag_list(), $t_is_ours ) ) );
			$this->assertSame(
				array( $t_second ),
				array_values( array_filter( prepare_tag_list( $t_issue_id ), $t_is_ours ) ) );
		} finally {
			bug_delete( $t_issue_id );
			foreach( array( $t_first, $t_second ) as $t_tag ) {
				if( isset( $t_tag['id'] ) ) {
					tag_delete( $t_tag['id'] );
				}
			}
		}
	}

	/**
	 * Tests prepare_relationship_type_list() lists the relationship types
	 * with the any and none entries only on request.
	 */
	public function testPrepareRelationshipTypeList() {
		$t_types = prepare_relationship_type_list();
		$t_ids = array_column( $t_types, 'id' );
		$this->assertNotContains( BUG_REL_ANY, $t_ids );
		$this->assertNotContains( BUG_REL_NONE, $t_ids );
		$this->assertContains( BUG_RELATED, $t_ids );
		$this->assertContains( BUG_DUPLICATE, $t_ids );

		$t_related = $t_types[array_search( BUG_RELATED, $t_ids )];
		$this->assertSame( 'related-to', $t_related['name'] );
		$this->assertSame( relationship_get_description_src_side( BUG_RELATED ), $t_related['label'] );

		$t_with_any = prepare_relationship_type_list( true, false );
		$this->assertSame(
			array( 'id' => BUG_REL_ANY, 'name' => 'any', 'label' => '[' . lang_get( 'any' ) . ']' ),
			$t_with_any[0] );
		$this->assertCount( count( $t_types ) + 1, $t_with_any );

		$t_with_none = prepare_relationship_type_list( false, true );
		$this->assertSame(
			array( 'id' => BUG_REL_NONE, 'name' => 'none', 'label' => '[' . lang_get( 'none' ) . ']' ),
			$t_with_none[0] );

		$t_with_both = prepare_relationship_type_list( true, true );
		$this->assertSame( array( BUG_REL_ANY, BUG_REL_NONE ), array_slice( array_column( $t_with_both, 'id' ), 0, 2 ) );
		$this->assertCount( count( $t_types ) + 2, $t_with_both );

		# The types follow the order they are defined in.
		global $g_relationships;
		$this->assertSame( array_keys( $g_relationships ), array_column( $t_types, 'id' ) );
		$this->assertSame( array_keys( $g_relationships ), array_slice( array_column( $t_with_both, 'id' ), 2 ) );
	}

	/**
	 * Gets a sorted copy of a list of ids.
	 *
	 * @param array $p_values The values.
	 *
	 * @return array The sorted values.
	 */
	private function sorted( array $p_values ): array {
		sort( $p_values );

		return $p_values;
	}

	/**
	 * Gets the sorted names of the entries of a list.
	 *
	 * @param array $p_list The list of entries.
	 *
	 * @return string[] The sorted names.
	 */
	private function sortedNames( array $p_list ): array {
		return $this->sorted( array_column( $p_list, 'name' ) );
	}
}
