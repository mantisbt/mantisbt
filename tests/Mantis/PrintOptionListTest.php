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
 * Test cases for the functions of the Print API that print option lists.
 *
 * @package    Tests
 * @subpackage PrintAPI
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

use DOMDocument;
use DOMElement;

/**
 * PHPUnit tests for the option list functions of the Print API.
 */
class PrintOptionListTest extends MantisCoreBase {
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
	 * Logs in as the administrator.
	 */
	protected function setUp(): void {
		parent::setUp();
		self::login();
		project_override( null );
	}

	/**
	 * Deletes the fixtures created by the test.
	 */
	protected function tearDown(): void {
		self::login();
		project_override( null );
		foreach( $this->user_ids as $t_user_id ) {
			user_delete( $t_user_id );
		}
		foreach( $this->project_ids as $t_project_id ) {
			project_delete( $t_project_id );
		}
		$this->clearProjectCaches();
		foreach( $this->config_backup as $t_config => $t_value ) {
			$this->restoreConfig( $t_config, $t_value );
		}

		parent::tearDown();
	}

	/**
	 * The options of a list are printed with the id as the value by default,
	 * and the label as the text, or the name when there is no label.
	 */
	public function testPrintOptionList() {
		$t_list = array(
			array( 'id' => 1, 'name' => 'first', 'label' => 'First' ),
			array( 'id' => 2, 'name' => 'second' ),
			array( 'id' => 3, 'name' => 'third', 'label' => 'Third' ),
		);

		$t_options = $this->printedOptions( function() use ( $t_list ) {
			print_option_list( $t_list, 2 );
		} );

		$this->assertSame(
			array(
				array( 'value' => '1', 'text' => 'First', 'selected' => false, 'disabled' => false ),
				array( 'value' => '2', 'text' => 'second', 'selected' => true, 'disabled' => false ),
				array( 'value' => '3', 'text' => 'Third', 'selected' => false, 'disabled' => false ),
			),
			$t_options );
	}

	/**
	 * The value of the options can be another key of the entries, and
	 * several options can be selected.
	 */
	public function testPrintOptionListValueKeyAndSeveralSelected() {
		$t_list = array(
			array( 'id' => 1, 'name' => 'first' ),
			array( 'id' => 2, 'name' => 'second' ),
			array( 'id' => 3, 'name' => 'third' ),
		);

		$t_options = $this->printedOptions( function() use ( $t_list ) {
			print_option_list( $t_list, array( 'first', 'third' ), 'name' );
		} );
		$this->assertSame( array( 'first', 'second', 'third' ), array_column( $t_options, 'value' ) );
		$this->assertSame( array( true, false, true ), array_column( $t_options, 'selected' ) );
	}

	/**
	 * An entry that is not enabled is disabled, and special characters
	 * are escaped in the value and the text.
	 */
	public function testPrintOptionListDisabledAndEscaping() {
		$t_list = array(
			array( 'id' => 1, 'name' => 'a', 'label' => 'A & "B" <i>', 'enabled' => true ),
			array( 'id' => 2, 'name' => 'b', 'enabled' => false ),
			array( 'id' => 3, 'name' => 'c' ),
		);

		$t_options = $this->printedOptions( function() use ( $t_list ) {
			print_option_list( $t_list, 0 );
		} );
		$this->assertSame( array( false, true, false ), array_column( $t_options, 'disabled' ) );
		$this->assertSame( 'A & "B" <i>', $t_options[0]['text'] );

		$t_html = $this->printed( function() use ( $t_list ) {
			print_option_list( $t_list, 0 );
		} );
		$this->assertStringContainsString( '>A &amp; &quot;B&quot; &lt;i&gt;</option>', $t_html );

		$t_list = array( array( 'name' => 'x"y&z', 'label' => 'label' ) );
		$t_html = $this->printed( function() use ( $t_list ) {
			print_option_list( $t_list, 'x"y&z', 'name' );
		} );
		$this->assertStringContainsString( '<option value="x&quot;y&amp;z" selected="selected">', $t_html );

		$this->assertSame( '', $this->printed( function() {
			print_option_list( array(), 0 );
		} ) );
	}

	/**
	 * The category option list has an entry for no category when it is
	 * allowed, with the selected category, and disabled ones disabled.
	 */
	public function testPrintCategoryOptionList() {
		$t_project_id = $this->createProject();
		$t_enabled_id = category_add( $t_project_id, 'enabled' );
		$t_disabled_id = category_add( $t_project_id, 'disabled' );
		category_update( $t_disabled_id, 'disabled', NO_USER, CATEGORY_STATUS_DISABLED );
		category_cache_flush();
		$this->setTestConfig( 'allow_no_category', ON );

		$t_options = $this->printedOptions( function() use ( $t_project_id, $t_enabled_id ) {
			print_category_option_list( $t_enabled_id, $t_project_id, false );
		} );

		$t_expected = array( '0', '1', (string)$t_enabled_id, (string)$t_disabled_id );
		$this->assertSame( $this->sorted( $t_expected, true ), $this->sorted( array_column( $t_options, 'value' ), true ) );
		$t_by_value = array_column( $t_options, null, 'value' );
		$this->assertSame( lang_get( 'no_category' ), $t_by_value['0']['text'] );
		$this->assertFalse( $t_by_value['0']['selected'] );
		$this->assertTrue( $t_by_value[(string)$t_enabled_id]['selected'] );
		$this->assertSame( 'enabled', $t_by_value[(string)$t_enabled_id]['text'] );
		$this->assertTrue( $t_by_value[(string)$t_disabled_id]['disabled'] );
		$this->assertFalse( $t_by_value[(string)$t_enabled_id]['disabled'] );

		# The entry for no category is selected when there is no category.
		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_category_option_list( 0, $t_project_id, true );
		} );
		$this->assertTrue( $t_options[0]['selected'] );
		$this->assertSame( '0', $t_options[0]['value'] );
		$this->assertNotContains( (string)$t_disabled_id, array_column( $t_options, 'value' ) );
	}

	/**
	 * When no category is allowed, a hidden and disabled entry is first, and
	 * the only category is selected by default.
	 */
	public function testPrintCategoryOptionListWithoutNoCategory() {
		$t_project_id = $this->createProject();
		$this->setTestConfig( 'allow_no_category', OFF );

		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_category_option_list( 0, $t_project_id, true );
		} );
		$this->assertCount( 2, $t_options, 'The placeholder and the global category are expected' );
		$this->assertSame( '', $t_options[0]['value'] );
		$this->assertTrue( $t_options[0]['disabled'] );
		$this->assertFalse( $t_options[0]['selected'] );
		$this->assertTrue( $t_options[1]['selected'], 'The only category is selected' );

		category_add( $t_project_id, 'another' );
		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_category_option_list( 0, $t_project_id, true );
		} );
		$this->assertCount( 3, $t_options );
		$this->assertTrue( $t_options[0]['selected'], 'The placeholder is selected' );
	}

	/**
	 * The enumeration option list has all the values, with the current
	 * one, or ones, selected.
	 */
	public function testPrintEnumStringOptionList() {
		$t_values = \MantisEnum::getValues( config_get( 'severity_enum_string' ) );

		$t_options = $this->printedOptions( function() {
			print_enum_string_option_list( 'severity', MINOR );
		} );
		$this->assertSame( array_map( 'strval', $t_values ), array_column( $t_options, 'value' ) );
		$t_selected = array_column( array_filter( $t_options, function( $p_option ) {
			return $p_option['selected'];
		} ), 'value' );
		$this->assertSame( array( (string)MINOR ), $t_selected );
		$this->assertSame(
			\MantisEnum::getLocalizedLabel( config_get( 'severity_enum_string' ), lang_get( 'severity_enum_string' ), MINOR ),
			array_column( $t_options, null, 'value' )[(string)MINOR]['text'] );

		$t_options = $this->printedOptions( function() {
			print_enum_string_option_list( 'severity', array( MINOR, MAJOR ) );
		} );
		$this->assertSame( 2, count( array_filter( array_column( $t_options, 'selected' ) ) ) );

		# The value is converted to integer, so a string selects it too.
		$t_options = $this->printedOptions( function() {
			print_enum_string_option_list( 'severity', (string)MINOR );
		} );
		$this->assertSame( 1, count( array_filter( array_column( $t_options, 'selected' ) ) ) );
	}

	/**
	 * The version option list has a blank entry unless not wanted, and
	 * the selected version.
	 */
	public function testPrintVersionOptionList() {
		$t_project_id = $this->createProject();
		version_add( $t_project_id, 'first', VERSION_RELEASED );
		version_add( $t_project_id, 'a&b', VERSION_FUTURE );

		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_version_option_list( 'a&b', $t_project_id );
		} );
		$this->assertSame( array( '', 'a&b', 'first' ), $this->sorted( array_column( $t_options, 'value' ) ) );
		$this->assertSame( '', $t_options[0]['value'] );
		$t_by_value = array_column( $t_options, null, 'value' );
		$this->assertTrue( $t_by_value['a&b']['selected'] );
		$this->assertFalse( $t_by_value['first']['selected'] );
		$this->assertFalse( $t_by_value['']['selected'] );

		$t_html = $this->printed( function() use ( $t_project_id ) {
			print_version_option_list( '', $t_project_id );
		} );
		$this->assertStringContainsString( '<option value="">&nbsp;</option>', $t_html );
		$this->assertStringContainsString( '<option value="a&amp;b">', $t_html );

		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_version_option_list( '', $t_project_id, VERSION_RELEASED, false );
		} );
		$this->assertSame( array( 'first' ), array_column( $t_options, 'value' ) );
	}

	/**
	 * The user option list has the users with the access level, with the
	 * selected user, and selects none for no user.
	 */
	public function testPrintUserOptionList() {
		$t_project_id = $this->createProject();
		$t_reporter_id = $this->createUser( REPORTER );
		$t_developer_id = $this->createUser( DEVELOPER );

		$t_options = $this->printedOptions( function() use ( $t_project_id, $t_developer_id ) {
			print_user_option_list( $t_developer_id, $t_project_id, DEVELOPER );
		} );
		$t_by_value = array_column( $t_options, null, 'value' );
		$this->assertTrue( $t_by_value[(string)$t_developer_id]['selected'] );
		$this->assertArrayNotHasKey( (string)$t_reporter_id, $t_by_value );
		$this->assertSame(
			user_get_expanded_name_from_row( user_cache_row( $t_developer_id ) ),
			$t_by_value[(string)$t_developer_id]['text'] );

		$t_options = $this->printedOptions( function() use ( $t_project_id, $t_reporter_id ) {
			print_user_option_list( $t_reporter_id, $t_project_id, DEVELOPER );
		} );
		$t_by_value = array_column( $t_options, null, 'value' );
		$this->assertTrue( $t_by_value[(string)$t_reporter_id]['selected'] );

		$t_options = $this->printedOptions( function() use ( $t_project_id ) {
			print_user_option_list( NO_USER, $t_project_id, REPORTER );
		} );
		$this->assertSame( array( false ), array_unique( array_column( $t_options, 'selected' ) ) );
	}

	/**
	 * The platform, OS and OS build option lists have the values of the
	 * profiles of the user, with the current one selected.
	 */
	public function testPrintProfileFieldOptionLists() {
		$t_user_id = $this->createUser( REPORTER );
		$t_profile_id = profile_create( $t_user_id, 'platform "1"', 'os 1', 'build 1', '' );

		$t_options = $this->printedOptions( function() use ( $t_user_id ) {
			print_platform_option_list( 'platform "1"', $t_user_id );
		} );
		$this->assertSame(
			array( array( 'value' => 'platform "1"', 'text' => 'platform "1"', 'selected' => true, 'disabled' => false ) ),
			$t_options );

		$t_options = $this->printedOptions( function() use ( $t_user_id ) {
			print_os_option_list( 'other', $t_user_id );
		} );
		$this->assertSame(
			array( array( 'value' => 'os 1', 'text' => 'os 1', 'selected' => false, 'disabled' => false ) ),
			$t_options );

		$t_options = $this->printedOptions( function() use ( $t_user_id ) {
			print_os_build_option_list( 'build 1', $t_user_id );
		} );
		$this->assertSame(
			array( array( 'value' => 'build 1', 'text' => 'build 1', 'selected' => true, 'disabled' => false ) ),
			$t_options );

		profile_delete( $t_user_id, $t_profile_id );
	}

	/**
	 * The relationship list box has the relationship types, with the
	 * default selected, and the entries for any and none on request.
	 */
	public function testPrintRelationshipListBox() {
		$t_html = $this->printed( function() {
			print_relationship_list_box( BUG_RELATED, 'rel_type', false, true );
		} );

		$t_doc = new DOMDocument();
		$t_doc->loadHTML( '<html><body>' . $t_html . '</body></html>' );
		$t_select = $t_doc->getElementsByTagName( 'select' )->item( 0 );
		$this->assertSame( 'rel_type', $t_select->getAttribute( 'name' ) );
		$this->assertSame( 'input-sm', $t_select->getAttribute( 'class' ) );

		$t_options = $this->parseOptions( $t_html );
		$t_by_value = array_column( $t_options, null, 'value' );
		$this->assertSame( (string)BUG_REL_NONE, $t_options[0]['value'] );
		$this->assertSame( '[' . lang_get( 'none' ) . ']', $t_options[0]['text'] );
		$this->assertArrayNotHasKey( (string)BUG_REL_ANY, $t_by_value );
		$this->assertTrue( $t_by_value[(string)BUG_RELATED]['selected'] );
		$this->assertFalse( $t_by_value[(string)BUG_DUPLICATE]['selected'] );
		$this->assertSame( relationship_get_description_src_side( BUG_RELATED ), $t_by_value[(string)BUG_RELATED]['text'] );

		$t_html = $this->printed( function() {
			print_relationship_list_box( BUG_REL_ANY, 'type', true, false, 'my-class' );
		} );
		$t_options = $this->parseOptions( $t_html );
		$this->assertSame( (string)BUG_REL_ANY, $t_options[0]['value'] );
		$this->assertTrue( $t_options[0]['selected'] );
		$this->assertStringContainsString( 'class="my-class" name="type"', $t_html );
		$this->assertNotContains( (string)BUG_REL_NONE, array_column( $t_options, 'value' ) );
	}

	/**
	 * Gets the output of a function.
	 *
	 * @param callable $p_function The function.
	 *
	 * @return string The output.
	 */
	private function printed( callable $p_function ): string {
		ob_start();
		try {
			$p_function();
		} finally {
			$t_output = ob_get_clean();
		}

		return $t_output;
	}

	/**
	 * Gets the options printed by a function.
	 *
	 * @param callable $p_function The function.
	 *
	 * @return array The options, each with value, text, selected and disabled.
	 */
	private function printedOptions( callable $p_function ): array {
		return $this->parseOptions( $this->printed( $p_function ) );
	}

	/**
	 * Parses the options in HTML.
	 *
	 * @param string $p_html The HTML.
	 *
	 * @return array The options, each with value, text, selected and disabled.
	 */
	private function parseOptions( string $p_html ): array {
		$t_doc = new DOMDocument();
		$t_doc->loadHTML( '<html><head><meta charset="utf-8"></head><body><select>' . $p_html . '</select></body></html>' );

		$t_options = array();
		/** @var DOMElement $t_element */
		foreach( $t_doc->getElementsByTagName( 'option' ) as $t_element ) {
			$t_options[] = array(
				'value' => $t_element->getAttribute( 'value' ),
				'text' => $t_element->textContent,
				'selected' => $t_element->hasAttribute( 'selected' ),
				'disabled' => $t_element->hasAttribute( 'disabled' ),
			);
		}

		return $t_options;
	}

	/**
	 * Sorts values.
	 *
	 * @param array $p_values The values.
	 * @param bool  $p_as_strings True to sort as strings.
	 *
	 * @return array The sorted values.
	 */
	private function sorted( array $p_values, bool $p_as_strings = false ): array {
		sort( $p_values, $p_as_strings ? SORT_STRING : SORT_REGULAR );

		return $p_values;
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
	 * Creates a project.
	 *
	 * @return int The project id.
	 */
	private function createProject(): int {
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
	 * Creates a user.
	 *
	 * @param int $p_access_level The access level of the user.
	 *
	 * @return int The user id.
	 */
	private function createUser( int $p_access_level ): int {
		$t_username = 'print_option_' . rand( 1, 1000000 );
		user_create( $t_username, 'password', $t_username . '@localhost.localdomain', $p_access_level, false, true );
		$t_user_id = (int)user_get_id_by_name( $t_username );
		$this->user_ids[] = $t_user_id;

		return $t_user_id;
	}
}
