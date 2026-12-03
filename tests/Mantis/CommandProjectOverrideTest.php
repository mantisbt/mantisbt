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
 * Test cases for the project override handling in Command
 *
 * @package    Tests
 * @subpackage Command
 * @copyright  Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link       http://www.mantisbt.org
 *
 * @noinspection PhpIllegalPsrClassPathInspection
 */

namespace Mantis\tests\Mantis;

use Exception;

/**
 * PHPUnit tests for Command::setProjectOverride()
 */
class CommandProjectOverrideTest extends MantisCoreBase {
	/**
	 * @var int|null Value of $g_project_override before the test
	 */
	private $savedOverride;

	/**
	 * Log in and remember the current project override.
	 */
	protected function setUp(): void {
		global $g_project_override;

		parent::setUp();
		self::login();
		$this->savedOverride = $g_project_override;
	}

	/**
	 * Restore the project override.
	 */
	protected function tearDown(): void {
		global $g_project_override;

		$g_project_override = $this->savedOverride;
		parent::tearDown();
	}

	/**
	 * The override set by the command applies during execution and is
	 * restored afterwards.
	 */
	public function testOverrideIsRestoredAfterExecute() {
		global $g_project_override;
		$g_project_override = 5;

		$t_command = new ProjectOverrideTestCommand( [ 'query' => [ 'project_id' => 7 ] ] );
		$t_result = $t_command->execute();

		$this->assertSame( 7, $t_result['during'], 'Override must apply during execution' );
		$this->assertSame( 5, $g_project_override, 'Previous override must be restored' );
	}

	/**
	 * A null override (no override active) is restored as null.
	 */
	public function testNullOverrideIsRestored() {
		global $g_project_override;
		$g_project_override = null;

		$t_command = new ProjectOverrideTestCommand( [ 'query' => [ 'project_id' => 7 ] ] );
		$t_command->execute();

		$this->assertNull( $g_project_override );
	}

	/**
	 * The override is restored when the command fails.
	 */
	public function testOverrideIsRestoredOnException() {
		global $g_project_override;
		$g_project_override = 5;

		$t_command = new ProjectOverrideTestCommand( [
			'query' => [ 'project_id' => 7 ],
			'options' => [ 'fail' => true ],
		] );

		try {
			$t_command->execute();
			$this->fail( 'Expected exception was not thrown' );
		} catch( Exception $e ) {
			$this->assertSame( 'process failed', $e->getMessage() );
		}

		$this->assertSame( 5, $g_project_override );
	}

	/**
	 * Calling the helper twice restores the value from before the first call.
	 */
	public function testRepeatedCallsRestoreOriginalValue() {
		global $g_project_override;
		$g_project_override = 5;

		$t_command = new ProjectOverrideTestCommand( [
			'query' => [ 'project_id' => 7 ],
			'options' => [ 'second_project_id' => 8 ],
		] );
		$t_result = $t_command->execute();

		$this->assertSame( 8, $t_result['during'] );
		$this->assertSame( 5, $g_project_override );
	}

	/**
	 * A nested command gets its own override, and the outer command gets
	 * its value back once the nested command is done.
	 */
	public function testNestedCommandRestoresOuterOverride() {
		global $g_project_override;
		$g_project_override = 5;

		$t_command = new ProjectOverrideTestCommand( [
			'query' => [ 'project_id' => 7 ],
			'options' => [ 'nested_project_id' => 9 ],
		] );
		$t_result = $t_command->execute();

		$this->assertSame( 9, $t_result['nested']['during'], 'Nested command must use its own project' );
		$this->assertSame( 7, $t_result['after_nested'], 'Outer command must get its project back' );
		$this->assertSame( 5, $g_project_override );
	}

	/**
	 * Commands that don't use the helper leave the override untouched.
	 */
	public function testCommandWithoutHelperDoesNotTouchOverride() {
		global $g_project_override;
		$g_project_override = 5;

		$t_command = new ProjectOverrideTestCommand( [] );
		$t_result = $t_command->execute();

		$this->assertSame( 5, $t_result['during'] );
		$this->assertSame( 5, $g_project_override );
	}

	/**
	 * Deleting a project must not leave the override on the deleted project,
	 * so that manage_proj_delete.php only resets the current project when
	 * the deleted project was the current one (#37523).
	 */
	public function testProjectDeleteRestoresOverride() {
		global $g_project_override;
		$g_project_override = null;

		$t_project_id = project_create( 'CommandProjectOverrideTest ' . rand( 1, 1000000 ), '', 10 );

		$t_command = new \ProjectDeleteCommand( [ 'query' => [ 'id' => $t_project_id ] ] );
		$t_command->execute();

		$this->assertFalse( project_exists( $t_project_id ), 'Project must be deleted' );
		$this->assertNull( $g_project_override, 'Override must not point to the deleted project' );
	}
}

/**
 * Command used to test the project override helper.
 *
 * query.project_id: project to set as override in validate()
 * options.second_project_id: project to set again in process()
 * options.nested_project_id: run a nested command with this project
 * options.fail: throw an exception in process()
 */
class ProjectOverrideTestCommand extends \Command {
	/**
	 * Set the override if a project id was given.
	 */
	protected function validate() {
		$t_project_id = $this->query( 'project_id' );
		if( $t_project_id !== null ) {
			$this->setProjectOverride( $t_project_id );
		}
	}

	/**
	 * Report the current project during execution.
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function process() {
		$t_second_project_id = $this->option( 'second_project_id' );
		if( $t_second_project_id !== null ) {
			$this->setProjectOverride( $t_second_project_id );
		}

		if( $this->option( 'fail', false ) ) {
			throw new Exception( 'process failed' );
		}

		$t_result = [ 'during' => helper_get_current_project() ];

		$t_nested_project_id = $this->option( 'nested_project_id' );
		if( $t_nested_project_id !== null ) {
			$t_nested = new ProjectOverrideTestCommand( [ 'query' => [ 'project_id' => $t_nested_project_id ] ] );
			$t_result['nested'] = $t_nested->execute();
			$t_result['after_nested'] = helper_get_current_project();
		}

		return $t_result;
	}
}
