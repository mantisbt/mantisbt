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
}
