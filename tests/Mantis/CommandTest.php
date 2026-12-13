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
 * Tests for the Command base class.
 *
 * @package Tests
 * @subpackage MantisCoreTests
 * @copyright Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 */

namespace Mantis\tests\Mantis;

/**
 * Test fixture for the Command base class input accessors.
 */
class CommandTest extends MantisCoreBase {
	/**
	 * Build a minimal command that does nothing, so accessors can be tested
	 * without any command specific validation or side effects.
	 *
	 * @param array $p_data The command data.
	 * @return \Command
	 */
	private function createCommand( array $p_data ) {
		return new class( $p_data ) extends \Command {
			protected function validate(): void {
			}

			protected function process(): array {
				return [];
			}

			public function public_project_config_get( $p_config, $p_project_id = null ) {
				return $this->project_config_get( $p_config, $p_project_id );
			}
		};
	}

	/**
	 * Accessors return the provided values before execute() is called.
	 *
	 * @return void
	 */
	public function testAccessorsReturnValuesBeforeExecute() {
		$t_command = $this->createCommand( [
			'query' => [ 'issue_id' => 12 ],
			'payload' => [ 'text' => 'some note' ],
			'options' => [ 'skip_moderation' => true ],
		] );

		$this->assertSame( 12, $t_command->query( 'issue_id' ) );
		$this->assertSame( 'some note', $t_command->payload( 'text' ) );
		$this->assertTrue( $t_command->option( 'skip_moderation' ) );
	}

	/**
	 * Accessors return the default for fields missing from a provided section.
	 *
	 * @return void
	 */
	public function testAccessorsReturnDefaultForMissingFieldsBeforeExecute() {
		$t_command = $this->createCommand( [
			'query' => [ 'issue_id' => 12 ],
			'payload' => [ 'text' => 'some note' ],
			'options' => [ 'skip_moderation' => true ],
		] );

		$this->assertNull( $t_command->query( 'missing' ) );
		$this->assertNull( $t_command->payload( 'missing' ) );
		$this->assertNull( $t_command->option( 'missing' ) );

		$this->assertSame( 'q', $t_command->query( 'missing', 'q' ) );
		$this->assertSame( 'p', $t_command->payload( 'missing', 'p' ) );
		$this->assertSame( 'o', $t_command->option( 'missing', 'o' ) );
	}

	/**
	 * Accessors return the default, without warnings, when whole sections
	 * (query, payload, options) are missing from the command data.
	 *
	 * @return void
	 */
	public function testAccessorsReturnDefaultForMissingSectionsBeforeExecute() {
		$t_command = $this->createCommand( [] );

		$this->assertNull( $t_command->query( 'issue_id' ) );
		$this->assertNull( $t_command->payload( 'text' ) );
		$this->assertNull( $t_command->option( 'skip_moderation' ) );

		$this->assertSame( 1, $t_command->query( 'issue_id', 1 ) );
		$this->assertSame( 'default', $t_command->payload( 'text', 'default' ) );
		$this->assertFalse( $t_command->option( 'skip_moderation', false ) );
	}

	/**
	 * Falsy values that are set are returned as is, not replaced by the default.
	 *
	 * @return void
	 */
	public function testAccessorsKeepFalsyValuesBeforeExecute() {
		$t_command = $this->createCommand( [
			'query' => [ 'zero' => 0, 'empty_string' => '' ],
			'payload' => [ 'false' => false, 'empty_array' => [] ],
			'options' => [ 'zero_string' => '0' ],
		] );

		$this->assertSame( 0, $t_command->query( 'zero', 'default' ) );
		$this->assertSame( '', $t_command->query( 'empty_string', 'default' ) );
		$this->assertFalse( $t_command->payload( 'false', 'default' ) );
		$this->assertSame( [], $t_command->payload( 'empty_array', 'default' ) );
		$this->assertSame( '0', $t_command->option( 'zero_string', 'default' ) );
	}

	/**
	 * A field explicitly set to null is treated the same as a missing field.
	 *
	 * @return void
	 */
	public function testAccessorsReturnDefaultForNullValuesBeforeExecute() {
		$t_command = $this->createCommand( [
			'query' => [ 'issue_id' => null ],
			'payload' => [ 'text' => null ],
			'options' => [ 'mute' => null ],
		] );

		$this->assertSame( 1, $t_command->query( 'issue_id', 1 ) );
		$this->assertSame( 'default', $t_command->payload( 'text', 'default' ) );
		$this->assertFalse( $t_command->option( 'mute', false ) );
	}

	/**
	 * *_key_exists() return true for specified keys, whatever their value,
	 * including empty, 0 and null.
	 *
	 * @return void
	 */
	public function testKeyExistsReturnsTrueForSpecifiedKeys() {
		$t_values = [
			'null' => null,
			'zero' => 0,
			'zero_string' => '0',
			'empty_string' => '',
			'false' => false,
			'empty_array' => [],
			'value' => 'value',
		];

		$t_command = $this->createCommand( [
			'query' => $t_values,
			'payload' => $t_values,
			'options' => $t_values,
		] );

		foreach( array_keys( $t_values ) as $t_key ) {
			$this->assertTrue( $t_command->query_key_exists( $t_key ), "query '$t_key'" );
			$this->assertTrue( $t_command->payload_key_exists( $t_key ), "payload '$t_key'" );
			$this->assertTrue( $t_command->option_key_exists( $t_key ), "option '$t_key'" );
		}
	}

	/**
	 * *_key_exists() return false for keys that are not specified.
	 *
	 * @return void
	 */
	public function testKeyExistsReturnsFalseForMissingKeys() {
		$t_command = $this->createCommand( [
			'query' => [ 'issue_id' => 1 ],
			'payload' => [ 'text' => 'note' ],
			'options' => [ 'mute' => true ],
		] );

		$this->assertFalse( $t_command->query_key_exists( 'missing' ) );
		$this->assertFalse( $t_command->payload_key_exists( 'missing' ) );
		$this->assertFalse( $t_command->option_key_exists( 'missing' ) );
	}

	/**
	 * *_key_exists() only look in their own section.
	 *
	 * @return void
	 */
	public function testKeyExistsOnlyChecksItsOwnSection() {
		$t_command = $this->createCommand( [
			'query' => [ 'in_query' => 1 ],
			'payload' => [ 'in_payload' => 1 ],
			'options' => [ 'in_options' => 1 ],
		] );

		$this->assertFalse( $t_command->payload_key_exists( 'in_query' ) );
		$this->assertFalse( $t_command->option_key_exists( 'in_query' ) );
		$this->assertFalse( $t_command->query_key_exists( 'in_payload' ) );
		$this->assertFalse( $t_command->option_key_exists( 'in_payload' ) );
		$this->assertFalse( $t_command->query_key_exists( 'in_options' ) );
		$this->assertFalse( $t_command->payload_key_exists( 'in_options' ) );
	}

	/**
	 * *_key_exists() return false, without warnings, when sections are missing
	 * or explicitly null.
	 *
	 * @return void
	 */
	public function testKeyExistsReturnsFalseForMissingOrNullSections() {
		$t_command = $this->createCommand( [] );
		$this->assertFalse( $t_command->query_key_exists( 'issue_id' ) );
		$this->assertFalse( $t_command->payload_key_exists( 'text' ) );
		$this->assertFalse( $t_command->option_key_exists( 'mute' ) );

		$t_command = $this->createCommand( [
			'query' => null,
			'payload' => null,
			'options' => null,
		] );
		$this->assertFalse( $t_command->query_key_exists( 'issue_id' ) );
		$this->assertFalse( $t_command->payload_key_exists( 'text' ) );
		$this->assertFalse( $t_command->option_key_exists( 'mute' ) );
	}

	/**
	 * Accessors work on a real command before execute(), without a logged-in
	 * user or any validation having run.
	 *
	 * @return void
	 */
	public function testRealCommandAccessorsBeforeExecute() {
		$t_command = new \CategoryDeleteCommand( [
			'query' => [ 'project_id' => 1, 'category_id' => 2 ],
			'options' => [ 'allow_reassign' => true ],
		] );

		$this->assertSame( 1, $t_command->query( 'project_id' ) );
		$this->assertSame( 2, $t_command->query( 'category_id' ) );
		$this->assertTrue( $t_command->option( 'allow_reassign', false ) );
		$this->assertSame( 0, $t_command->option( 'new_category_id', 0 ) );
		$this->assertNull( $t_command->payload( 'name' ) );
	}

	/**
	 * project_config_get() returns the project's value and ignores a
	 * current user override. With no project id, it uses the project override.
	 *
	 * @return void
	 */
	public function testProjectConfigGetIgnoresUserOverride() {
		global $g_project_override;

		self::login();
		$t_option = 'manage_project_threshold';
		$t_project_id = 1;
		$t_user_id = auth_get_current_user_id();
		$t_project_value = 61;
		$t_user_value = 62;

		$t_project_had_value = config_is_set_in_database( $t_option, ALL_USERS, $t_project_id );
		$t_project_old_value = config_get( $t_option, null, ALL_USERS, $t_project_id );
		$t_user_had_value = config_is_set_in_database( $t_option, $t_user_id, $t_project_id );
		$t_user_old_value = config_get( $t_option, null, $t_user_id, $t_project_id );
		$t_old_override = $g_project_override;

		config_set( $t_option, $t_project_value, ALL_USERS, $t_project_id );
		config_set( $t_option, $t_user_value, $t_user_id, $t_project_id );

		try {
			$t_command = $this->createCommand( [] );

			# Sanity check: the user override applies when looking up for the user
			$this->assertSame( $t_user_value, (int)config_get( $t_option, null, $t_user_id, $t_project_id ) );

			$this->assertSame( $t_project_value, (int)$t_command->public_project_config_get( $t_option, $t_project_id ) );

			$g_project_override = $t_project_id;
			$this->assertSame( $t_project_value, (int)$t_command->public_project_config_get( $t_option ) );
		} finally {
			$g_project_override = $t_old_override;

			if( $t_user_had_value ) {
				config_set( $t_option, $t_user_old_value, $t_user_id, $t_project_id );
			} else {
				config_delete( $t_option, $t_user_id, $t_project_id );
			}

			if( $t_project_had_value ) {
				config_set( $t_option, $t_project_old_value, ALL_USERS, $t_project_id );
			} else {
				config_delete( $t_option, ALL_USERS, $t_project_id );
			}
		}
	}
}
