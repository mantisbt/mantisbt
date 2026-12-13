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

use Mantis\Exceptions\ServiceException;

/**
 * Test fixture for the Command base class input accessors.
 */
class CommandTest extends MantisCoreBase {
	/**
	 * @var int|null Project override before each test, restored after it.
	 */
	private $saved_project_override;

	/**
	 * Save the project override, since some tests change it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->saved_project_override = project_override_get();
	}

	/**
	 * Restore the project override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		project_override( $this->saved_project_override );
		parent::tearDown();
	}

	/**
	 * Build a minimal command that does nothing by default, so accessors can
	 * be tested without any command specific validation or side effects.
	 *
	 * @param array         $p_data     The command data.
	 * @param callable|null $p_validate Called by validate() with the command.
	 * @param callable|null $p_process  Called by process() with the command;
	 *                                  its return value is the result.
	 * @return \Command
	 */
	private function createCommand( array $p_data, ?callable $p_validate = null, ?callable $p_process = null ) {
		return new class( $p_data, $p_validate, $p_process ) extends \Command {
			private $validate_fn;
			private $process_fn;

			public function __construct( array $p_data, ?callable $p_validate, ?callable $p_process ) {
				parent::__construct( $p_data );
				$this->validate_fn = $p_validate;
				$this->process_fn = $p_process;
			}

			protected function validate(): void {
				if( $this->validate_fn ) {
					( $this->validate_fn )( $this );
				}
			}

			protected function process(): array {
				return $this->process_fn ? ( $this->process_fn )( $this ) : [];
			}

			public function public_project_config_get( $p_config ) {
				return $this->project_config_get( $p_config );
			}

			public function public_project_push_current( $p_project_id ) {
				return $this->project_push_current( $p_project_id );
			}

			public function public_project_pop_current() {
				return $this->project_pop_current();
			}
		};
	}

	/**
	 * Commands written against the original Command API, e.g. in plugins,
	 * keep working: they can override the constructor without calling the
	 * parent one, read and write $this->data directly, and declare
	 * validate() and process() as public.
	 *
	 * @return void
	 */
	public function testLegacyCommandUsingDataProperty() {
		self::login();

		$t_command = new class( [ 'payload' => [ 'text' => 'hello' ] ] ) extends \Command {
			public function __construct( array $p_data ) {
				$this->data = $p_data;
			}

			public function validate() {
				$this->data['payload']['validated'] = true;
			}

			public function process() {
				return [
					'text' => $this->data['payload']['text'],
					'validated' => $this->payload( 'validated' ),
					'query' => $this->data['query'],
					'options' => $this->data['options'],
					'validated_exists' => $this->payload_key_exists( 'validated' ),
				];
			}
		};

		$t_result = $t_command->execute();
		$this->assertSame( 'hello', $t_result['text'] );
		$this->assertTrue( $t_result['validated'] );
		$this->assertSame( [], $t_result['query'] );
		$this->assertSame( [], $t_result['options'] );
		$this->assertTrue( $t_result['validated_exists'] );
	}

	/**
	 * The $query, $payload and $options fields are always arrays, set to the
	 * supplied sections or empty arrays, and stay in sync with $data in both
	 * directions.
	 *
	 * @return void
	 */
	public function testDataSectionFieldsAreBoundToData() {
		$t_command = new class( [ 'query' => [ 'id' => 1 ], 'payload' => null ] ) extends \Command {
			protected function validate() {}
			protected function process() { return []; }

			public function sections() {
				return [ $this->query, $this->payload, $this->options ];
			}

			public function set_via_data( $p_section, $p_key, $p_value ) {
				$this->data[$p_section][$p_key] = $p_value;
			}

			public function set_payload_field( $p_key, $p_value ) {
				$this->payload[$p_key] = $p_value;
			}

			public function data() {
				return $this->data;
			}
		};

		$this->assertSame( [ [ 'id' => 1 ], [], [] ], $t_command->sections() );

		$t_command->set_via_data( 'options', 'mute', true );
		$this->assertTrue( $t_command->option( 'mute' ) );
		$this->assertTrue( $t_command->option_key_exists( 'mute' ) );

		$t_command->set_payload_field( 'text', 'hello' );
		$this->assertSame( 'hello', $t_command->data()['payload']['text'] );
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
	 * project_config_get() returns the pushed project's value and ignores a
	 * current user override.
	 *
	 * @return void
	 */
	public function testProjectConfigGetIgnoresUserOverride() {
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
		$t_old_override = project_override_get();

		config_set( $t_option, $t_project_value, ALL_USERS, $t_project_id );
		config_set( $t_option, $t_user_value, $t_user_id, $t_project_id );

		try {
			$t_command = $this->createCommand( [] );

			# Sanity check: the user override applies when looking up for the user
			$t_user_config = config_get( $t_option, null, $t_user_id, $t_project_id );
			$this->assertSame( $t_user_value, (int)$t_user_config );

			$t_command->public_project_push_current( $t_project_id );
			$t_pushed_config = $t_command->public_project_config_get( $t_option );
			$this->assertSame( $t_project_value, (int)$t_pushed_config );
		} finally {
			project_override( $t_old_override );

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

	/**
	 * project_push_current() sets the project override and
	 * project_pop_current() restores the previous one.
	 *
	 * @return void
	 */
	public function testProjectPushPopRestoresPreviousOverride() {
		project_override( null );
		$t_command = $this->createCommand( [] );

		$t_command->public_project_push_current( 5 );
		$this->assertSame( 5, project_override_get() );
		$this->assertSame( 5, helper_get_current_project() );

		$t_command->public_project_pop_current();
		$this->assertNull( project_override_get() );
	}

	/**
	 * Nested pushes are restored in reverse order.
	 *
	 * @return void
	 */
	public function testProjectPushPopNested() {
		project_override( 1 );
		$t_command = $this->createCommand( [] );

		$t_command->public_project_push_current( 2 );
		$t_command->public_project_push_current( 3 );
		$this->assertSame( 3, project_override_get() );

		$t_command->public_project_pop_current();
		$this->assertSame( 2, project_override_get() );

		$t_command->public_project_pop_current();
		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * project_pop_current() does nothing when nothing was pushed, including
	 * after all pushes were popped.
	 *
	 * @return void
	 */
	public function testProjectPopDoesNothingWhenNothingPushed() {
		project_override( 7 );
		$t_command = $this->createCommand( [] );

		$t_command->public_project_pop_current();
		$this->assertSame( 7, project_override_get() );

		$t_command->public_project_push_current( 8 );
		$t_command->public_project_pop_current();
		$t_command->public_project_pop_current();
		$this->assertSame( 7, project_override_get() );
	}

	/**
	 * project_push_current() and project_pop_current() switch the project
	 * that project_config_get() reads from, without reloading the config
	 * cache.
	 *
	 * @return void
	 */
	public function testProjectPushPopSwitchConfigWithoutCacheReload() {
		self::login();
		$t_option = 'manage_project_threshold';
		$t_project_id = 1;
		$t_project_value = 63;

		$t_had_value = config_is_set_in_database( $t_option, ALL_USERS, $t_project_id );
		$t_old_value = config_get( $t_option, null, ALL_USERS, $t_project_id );
		$t_old_override = project_override( null );
		config_set( $t_option, $t_project_value, ALL_USERS, $t_project_id );

		try {
			$t_all_projects_value = config_get( $t_option, null, NO_USER, ALL_PROJECTS );
			$this->assertTrue( $GLOBALS['g_cache_filled'] );

			$t_command = $this->createCommand( [] );
			$t_command->public_project_push_current( $t_project_id );
			$this->assertSame( $t_project_value, (int)$t_command->public_project_config_get( $t_option ) );

			$t_command->public_project_push_current( ALL_PROJECTS );
			$this->assertEquals( $t_all_projects_value, $t_command->public_project_config_get( $t_option ) );

			$t_command->public_project_pop_current();
			$this->assertSame( $t_project_value, (int)$t_command->public_project_config_get( $t_option ) );

			$this->assertTrue( $GLOBALS['g_cache_filled'], 'config cache was reloaded' );
		} finally {
			project_override( $t_old_override );

			if( $t_had_value ) {
				config_set( $t_option, $t_old_value, ALL_USERS, $t_project_id );
			} else {
				config_delete( $t_option, ALL_USERS, $t_project_id );
			}
		}
	}

	/**
	 * Each command has its own stack: a command can't pop what another
	 * command pushed.
	 *
	 * @return void
	 */
	public function testProjectStackIsPerCommand() {
		project_override( null );
		$t_outer = $this->createCommand( [] );
		$t_inner = $this->createCommand( [] );

		$t_outer->public_project_push_current( 2 );
		$t_inner->public_project_pop_current();
		$this->assertSame( 2, project_override_get() );

		$t_inner->public_project_push_current( 3 );
		$t_inner->public_project_pop_current();
		$this->assertSame( 2, project_override_get() );

		$t_outer->public_project_pop_current();
		$this->assertNull( project_override_get() );
	}

	/**
	 * project_push_current() returns the previous project override.
	 *
	 * @return void
	 */
	public function testProjectPushReturnsPreviousOverride() {
		project_override( null );
		$t_command = $this->createCommand( [] );

		$this->assertNull( $t_command->public_project_push_current( 2 ) );
		$this->assertSame( 2, $t_command->public_project_push_current( 3 ) );
		$this->assertSame( 3, $t_command->public_project_push_current( 3 ) );
	}

	/**
	 * execute() pops all projects still pushed when the command completes,
	 * restoring the project override from before execution.
	 *
	 * @return void
	 */
	public function testExecutePopsAllPushedProjects() {
		self::login();
		project_override( 1 );

		$t_command = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
			},
			function( $p_command ) {
				$p_command->public_project_push_current( 3 );
				return [ 'override' => project_override_get() ];
			}
		);

		$t_result = $t_command->execute();

		$this->assertSame( 3, $t_result['override'] );
		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * execute() pops all pushed projects when the command throws.
	 *
	 * @return void
	 */
	public function testExecutePopsAllPushedProjectsOnException() {
		self::login();
		project_override( null );

		$t_command = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
				$p_command->public_project_push_current( 3 );
				throw new \RuntimeException( 'validation failed' );
			}
		);

		try {
			$t_command->execute();
			$this->fail( 'Expected exception was not thrown' );
		} catch( \RuntimeException $e ) {
			$this->assertSame( 'validation failed', $e->getMessage() );
		}

		$this->assertNull( project_override_get() );
	}

	/**
	 * execute() leaves the project override alone when nothing was pushed or
	 * everything pushed was already popped.
	 *
	 * @return void
	 */
	public function testExecuteWithNothingPushedLeavesOverride() {
		self::login();
		project_override( 4 );

		$t_command = $this->createCommand(
			[],
			null,
			function( $p_command ) {
				$p_command->public_project_push_current( 5 );
				$p_command->public_project_pop_current();
				return [];
			}
		);

		$t_command->execute();

		$this->assertSame( 4, project_override_get() );
	}

	/**
	 * A nested command restores the outer command's project when it
	 * completes, without popping what the outer command pushed.
	 *
	 * @return void
	 */
	public function testNestedExecuteRestoresOuterProject() {
		self::login();
		project_override( null );

		$t_inner = $this->createCommand(
			[],
			null,
			function( $p_command ) {
				$p_command->public_project_push_current( 3 );
				return [];
			}
		);

		$t_outer = $this->createCommand(
			[],
			null,
			function( $p_command ) use ( $t_inner ) {
				$p_command->public_project_push_current( 2 );
				$t_inner->execute();
				return [ 'override' => project_override_get() ];
			}
		);

		$t_result = $t_outer->execute();

		$this->assertSame( 2, $t_result['override'] );
		$this->assertNull( project_override_get() );
	}

	/**
	 * A wrapping command calling wrapped_validate() and wrapped_process()
	 * from its own validate() and process() gets the wrapped command's
	 * result, and its own project override is restored after each call.
	 *
	 * @return void
	 */
	public function testWrappedValidateAndProcessRestoreWrappingProject() {
		self::login();
		project_override( null );

		$t_inner = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 3 );
			},
			function( $p_command ) {
				$p_command->public_project_push_current( 4 );
				return [ 'inner_override' => project_override_get() ];
			}
		);

		$t_outer = $this->createCommand(
			[],
			function( $p_command ) use ( $t_inner ) {
				$p_command->public_project_push_current( 2 );
				$t_inner->wrapped_validate();
				$GLOBALS['command_test_after_validate'] = project_override_get();
			},
			function( $p_command ) use ( $t_inner ) {
				$t_result = $t_inner->wrapped_process();
				$t_result['outer_override'] = project_override_get();
				return $t_result;
			}
		);

		$t_result = $t_outer->execute();

		$this->assertSame( 2, $GLOBALS['command_test_after_validate'] );
		unset( $GLOBALS['command_test_after_validate'] );
		$this->assertSame( 4, $t_result['inner_override'] );
		$this->assertSame( 2, $t_result['outer_override'] );
		$this->assertNull( project_override_get() );
	}

	/**
	 * process() run via wrapped_process() is in the project context that
	 * validate() left via wrapped_validate(), as with execute(), while the
	 * caller's project override is restored in between and after.
	 *
	 * @return void
	 */
	public function testWrappedProcessUsesProjectPushedByValidate() {
		project_override( 1 );

		$t_command = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
				$p_command->public_project_push_current( 3 );
			},
			function( $p_command ) {
				return [
					'override' => project_override_get(),
					'threshold' => $p_command->public_project_config_get( 'manage_project_threshold' ),
				];
			}
		);

		$t_command->wrapped_validate();
		$this->assertSame( 1, project_override_get() );

		$t_result = $t_command->wrapped_process();
		$this->assertSame( 3, $t_result['override'] );
		$this->assertSame(
			config_get( 'manage_project_threshold', null, NO_USER, 3 ),
			$t_result['threshold'] );
		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * process() run via wrapped_process() has no pushed project when
	 * validate() didn't leave one.
	 *
	 * @return void
	 */
	public function testWrappedProcessWithNothingPushedByValidate() {
		project_override( 1 );

		$t_command = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
				$p_command->public_project_pop_current();
			},
			function( $p_command ) {
				return [ 'override' => project_override_get() ];
			}
		);

		$t_command->wrapped_validate();
		$t_result = $t_command->wrapped_process();

		$this->assertSame( 1, $t_result['override'] );
		$this->assertSame( 1, project_override_get() );

		$this->expectException( ServiceException::class );
		$t_command->public_project_config_get( 'manage_project_threshold' );
	}

	/**
	 * A real command that pushes its project in validate() and depends on it
	 * in process() works via wrapped_validate() and wrapped_process().
	 *
	 * @return void
	 */
	public function testRealCommandViaWrappedValidateAndProcess() {
		self::login();

		$t_saved_override = project_override( null );
		try {
			$t_command = new \CategoryGetCommand( [ 'query' => [ 'project_id' => 1 ] ] );
			$t_command->wrapped_validate();
			$this->assertNull( project_override_get() );

			$t_result = $t_command->wrapped_process();
			$this->assertArrayHasKey( 'categories', $t_result );
			$this->assertNull( project_override_get() );
		} finally {
			project_override( $t_saved_override );
		}
	}

	/**
	 * wrapped_validate() pops all projects it pushed when validate() throws.
	 *
	 * @return void
	 */
	public function testWrappedValidatePopsAllPushedProjectsOnException() {
		project_override( 1 );

		$t_command = $this->createCommand(
			[],
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
				$p_command->public_project_push_current( 3 );
				throw new \RuntimeException( 'validation failed' );
			}
		);

		try {
			$t_command->wrapped_validate();
			$this->fail( 'Expected exception was not thrown' );
		} catch( \RuntimeException $e ) {
			$this->assertSame( 'validation failed', $e->getMessage() );
		}

		$this->assertSame( 1, project_override_get() );
	}

	/**
	 * wrapped_process() pops all projects it pushed when process() throws.
	 *
	 * @return void
	 */
	public function testWrappedProcessPopsAllPushedProjectsOnException() {
		project_override( null );

		$t_command = $this->createCommand(
			[],
			null,
			function( $p_command ) {
				$p_command->public_project_push_current( 2 );
				throw new \RuntimeException( 'processing failed' );
			}
		);

		try {
			$t_command->wrapped_process();
			$this->fail( 'Expected exception was not thrown' );
		} catch( \RuntimeException $e ) {
			$this->assertSame( 'processing failed', $e->getMessage() );
		}

		$this->assertNull( project_override_get() );
	}

	/**
	 * project_pop_current() returns the project override after the pop:
	 * the restored one, or the unchanged current one when nothing was pushed.
	 *
	 * @return void
	 */
	public function testProjectPopReturnsNewOverride() {
		project_override( 1 );
		$t_command = $this->createCommand( [] );

		$this->assertSame( 1, $t_command->public_project_pop_current() );

		$t_command->public_project_push_current( 2 );
		$t_command->public_project_push_current( 3 );
		$this->assertSame( 2, $t_command->public_project_pop_current() );
		$this->assertSame( 1, $t_command->public_project_pop_current() );
		$this->assertSame( 1, $t_command->public_project_pop_current() );

		project_override( null );
		$t_command->public_project_push_current( 4 );
		$this->assertNull( $t_command->public_project_pop_current() );
	}

	/**
	 * project_config_get() throws when no project was pushed, including
	 * after all pushed projects were popped.
	 *
	 * @return void
	 */
	public function testProjectConfigGetThrowsWithoutProject() {
		# A project override set outside the command doesn't count as pushed
		project_override( 1 );
		$t_command = $this->createCommand( [] );

		try {
			$t_command->public_project_config_get( 'manage_project_threshold' );
			$this->fail( 'Expected exception was not thrown' );
		} catch( ServiceException $e ) {
			$this->assertSame( ERROR_GENERIC, $e->getCode() );
		}

		$t_command->public_project_push_current( 1 );
		$t_command->public_project_pop_current();

		$this->expectException( ServiceException::class );
		$t_command->public_project_config_get( 'manage_project_threshold' );
	}

	/**
	 * project_override() sets the override, returns the previous one, and
	 * accepts null to clear it.
	 *
	 * @return void
	 */
	public function testProjectOverrideReturnsPrevious() {
		project_override( null );

		$this->assertNull( project_override( 2 ) );
		$this->assertSame( 2, project_override_get() );
		$this->assertSame( 2, helper_get_current_project() );

		$this->assertSame( 2, project_override( 3 ) );
		$this->assertSame( 3, project_override( null ) );
		$this->assertNull( project_override_get() );
	}

	/**
	 * project_override() casts project ids to integers.
	 *
	 * @return void
	 */
	public function testProjectOverrideCastsToInteger() {
		project_override( '5' );
		$this->assertSame( 5, project_override_get() );
		$this->assertSame( 5, project_override( '6' ) );
		$this->assertSame( 6, project_override_get() );
	}

	/**
	 * project_override() doesn't flush the config cache, since cached values
	 * are keyed by project.
	 *
	 * @return void
	 */
	public function testProjectOverrideKeepsConfigCache() {
		project_override( 2 );

		$GLOBALS['g_cache_config']['command_test_sentinel'] = true;
		project_override( 3 );
		project_override( null );
		$this->assertTrue( isset( $GLOBALS['g_cache_config']['command_test_sentinel'] ) );
		unset( $GLOBALS['g_cache_config']['command_test_sentinel'] );
	}
}
