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
