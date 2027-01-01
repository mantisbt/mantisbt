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

namespace Mantis\tests\Mantis;

use Mantis\Exceptions\ClientException;

/** Tests for partial issue updates and their side effects. */
class IssueUpdateCommandTest extends MantisCoreBase {
	private int $issue_id;

	protected function setUp(): void {
		parent::setUp();
		self::login();
		$t_bug = new \BugData();
		$t_bug->project_id = 1;
		$t_bug->category_id = 1;
		$t_bug->reporter_id = auth_get_current_user_id();
		$t_bug->summary = 'Original summary';
		$t_bug->description = 'Original description';
		$t_bug->due_date = 1800000000;
		$this->issue_id = $t_bug->create();
	}

	protected function tearDown(): void {
		if( isset( $this->issue_id ) ) {
			bug_delete( $this->issue_id );
		}
		parent::tearDown();
	}

	/** Build an update against the fixture issue. */
	private function update( array $p_payload, array $p_options = [] ): array {
		return ( new \IssueUpdateCommand( [
			'query' => [ 'issue_id' => $this->issue_id ],
			'payload' => $p_payload,
			'options' => $p_options,
		] ) )->execute();
	}

	public function testPartialUpdateAndExplicitClear(): void {
		$t_project = project_override_get();
		$t_result = $this->update( [
			'summary' => 'Revised',
			'priority' => [ 'name' => 'high' ],
			'note' => [ 'text' => 'Changed priority', 'view_state' => [ 'id' => VS_PRIVATE ] ],
		] );
		$this->assertSame( $this->issue_id, $t_result['issue_id'] );
		$this->assertSame( $t_project, project_override_get() );
		$t_bug = bug_get( $this->issue_id, true );
		$this->assertSame( 'Revised', $t_bug->summary );
		$this->assertSame( 'Original description', $t_bug->description );
		$this->assertSame( HIGH, $t_bug->priority );
		$this->assertEquals( 1800000000, $t_bug->due_date );
		$t_note = bugnote_get_latest_id( $this->issue_id );
		$this->assertSame( 'Changed priority', bugnote_get_text( $t_note ) );
		$this->assertEquals( VS_PRIVATE, bugnote_get_field( $t_note, 'view_state' ) );
		$this->update( [ 'due_date' => null ] );
		$this->assertEquals( date_get_null(), bug_get_field( $this->issue_id, 'due_date' ) );
	}

	/** Check that rejected requests never reach persistence. */
	private function assertRejected( int $p_code, array $p_payload, array $p_options = [] ): void {
		$t_project = project_override_get();
		$t_history = history_get_raw_events_array( $this->issue_id );
		try {
			$this->update( $p_payload, $p_options );
			$this->fail( 'Invalid update accepted' );
		} catch( ClientException $e ) {
			$this->assertSame( $p_code, $e->getCode(), $e->getMessage() );
		}
		$this->assertSame( $t_project, project_override_get() );
		$this->assertSame( $t_history, history_get_raw_events_array( $this->issue_id ) );
	}

	public function testRejectedUpdatesLeaveNoChanges(): void {
		foreach( [
			[ [ 'project' => [ 'id' => 2 ] ], ERROR_INVALID_FIELD_VALUE ],
			[ [ 'id' => $this->issue_id + 1 ], ERROR_INVALID_FIELD_VALUE ],
			[ [ 'severity' => [ 'id' => 999 ] ], ERROR_INVALID_FIELD_VALUE ],
			[ [ 'summary' => "Two\nlines" ], ERROR_INVALID_FIELD_VALUE ],
			[ [ 'tags' => [ [] ] ], ERROR_INVALID_FIELD_VALUE ],
			[ [ 'resolution' => [ 'id' => FIXED ] ], ERROR_INVALID_RESOLUTION ],
		] as [ $t_patch, $t_code ] ) {
			$this->assertRejected( $t_code, $t_patch + [ 'summary' => 'Invalid change', 'notes' => [ [ 'text' => 'Pending' ] ] ] );
		}
		$this->assertSame( 'Original summary', bug_get_field( $this->issue_id, 'summary' ) );
		$this->assertSame( 0, bugnote_get_latest_id( $this->issue_id ) );
	}

	public function testStaleFormCannotOverwriteNewerEdit(): void {
		$this->assertRejected( ERROR_BUG_CONFLICTING_EDIT, [ 'summary' => 'Stale edit' ],
			[ 'form' => true, 'last_updated' => 1 ] );
		$this->assertSame( 'Original summary', bug_get_field( $this->issue_id, 'summary' ) );
	}

	public function testFormUpdatesExtendedFieldsAndHistory(): void {
		$t_fields = [
			'summary' => 'Updated summary',
			'description' => "First line\nSecond line",
			'steps_to_reproduce' => 'Open the report',
			'additional_information' => 'Only on mobile',
			'platform' => 'arm64', 'os' => 'Android', 'os_build' => '14',
		];
		$this->update( $t_fields + [ 'reproducibility' => [ 'id' => REPRODUCIBILITY_ALWAYS ] ], [
			'form' => true, 'last_updated' => (string)bug_get_field( $this->issue_id, 'last_updated' ),
		] );
		$t_bug = bug_get( $this->issue_id, true );
		foreach( $t_fields as $t_field => $t_value ) {
			$this->assertSame( $t_value, $t_bug->$t_field, $t_field );
		}
		$this->assertSame( REPRODUCIBILITY_ALWAYS, $t_bug->reproducibility );
		$t_events = array_column( history_get_raw_events_array( $this->issue_id ), null, 'field' );
		$this->assertSame( 'Original summary', $t_events['summary']['old_value'] );
		$this->assertSame( 'Updated summary', $t_events['summary']['new_value'] );
		$this->update( [ 'steps_to_reproduce' => '' ], [ 'form' => true ] );
		$t_bug = bug_get( $this->issue_id, true );
		$this->assertSame( '', $t_bug->steps_to_reproduce );
		$this->assertSame( $t_fields['description'], $t_bug->description );
	}

	public function testAssignmentAndExplicitUnassignment(): void {
		$t_user = auth_get_current_user_id();
		$t_options = [ 'group_action' => true, 'action_type' => BUG_UPDATE_TYPE_ASSIGN ];
		$this->update( [ 'handler' => [ 'id' => $t_user ] ], $t_options );
		$this->assertEquals( ASSIGNED, bug_get_field( $this->issue_id, 'status' ) );
		$this->update( [ 'priority' => [ 'id' => HIGH ] ] );
		$this->assertEquals( $t_user, bug_get_field( $this->issue_id, 'handler_id' ) );
		$this->update( [ 'handler' => [ 'id' => NO_USER ] ], $t_options );
		$this->assertEquals( NO_USER, bug_get_field( $this->issue_id, 'handler_id' ) );
		$this->update( [ 'handler' => [ 'name' => user_get_name( $t_user ) ] ] );
		$this->assertEquals( $t_user, bug_get_field( $this->issue_id, 'handler_id' ) );
		$this->update( [ 'handler' => null ] );
		$this->assertEquals( NO_USER, bug_get_field( $this->issue_id, 'handler_id' ) );
	}

	public function testSingleFieldGroupActions(): void {
		$t_category = category_add( 1, uniqid( 'category' ) );
		try {
			foreach( [
				[ 'category', [ 'id' => $t_category ], 'category_id', $t_category ],
				[ 'build', '2026.04', 'build', '2026.04' ],
				[ 'severity', [ 'id' => MAJOR ], 'severity', MAJOR ],
				[ 'priority', [ 'id' => HIGH ], 'priority', HIGH ],
				[ 'view_state', [ 'id' => VS_PRIVATE ], 'view_state', VS_PRIVATE ],
				[ 'due_date', 1810000000, 'due_date', 1810000000 ],
				[ 'sticky', true, 'sticky', 1 ],
			] as [ $t_key, $t_value, $t_field, $t_expected ] ) {
				$this->update( [ $t_key => $t_value ], [ 'group_action' => true ] );
				$this->assertEquals( $t_expected, bug_get_field( $this->issue_id, $t_field ), $t_key );
			}
			$this->update( [ 'sticky' => false ], [ 'form' => true, 'mute' => true ] );
			$this->assertEquals( 0, bug_get_field( $this->issue_id, 'sticky' ) );
			$this->assertEquals( $t_category, bug_get_field( $this->issue_id, 'category_id' ) );
		} finally {
			category_remove( $t_category, 1 );
		}
	}

	public function testGroupResolveAndClose(): void {
		$t_version = uniqid( 'release' );
		$t_id = version_add( 1, $t_version, VERSION_RELEASED );
		try {
			$this->update( [ 'version' => $t_version ], [ 'group_action' => true ] );
			$this->update( [ 'target_version' => $t_version ], [ 'group_action' => true ] );
			$this->update( [
				'handler' => [ 'id' => auth_get_current_user_id() ],
				'status' => [ 'id' => RESOLVED ], 'resolution' => [ 'id' => FIXED ],
				'fixed_in_version' => $t_version,
				'note' => [ 'text' => 'Fixed in release', 'view_state' => [ 'id' => VS_PRIVATE ] ],
			], [ 'group_action' => true, 'action_type' => BUG_UPDATE_TYPE_CHANGE_STATUS ] );
			$t_bug = bug_get( $this->issue_id );
			$this->assertSame( RESOLVED, $t_bug->status );
			$this->assertSame( auth_get_current_user_id(), $t_bug->handler_id );
			$this->assertSame( $t_version, $t_bug->version );
			$this->assertSame( $t_version, $t_bug->target_version );
			$this->assertSame( $t_version, $t_bug->fixed_in_version );
			$t_note = bugnote_get_latest_id( $this->issue_id );
			$this->assertSame( 'Fixed in release', bugnote_get_text( $t_note ) );
			$this->assertEquals( VS_PRIVATE, bugnote_get_field( $t_note, 'view_state' ) );
			$this->update( [ 'status' => [ 'id' => CLOSED ] ],
				[ 'group_action' => true, 'action_type' => BUG_UPDATE_TYPE_CLOSE ] );
			$this->assertEquals( CLOSED, bug_get_field( $this->issue_id, 'status' ) );
			$this->assertEquals( FIXED, bug_get_field( $this->issue_id, 'resolution' ) );
			$this->assertCount( 1, bugnote_get_all_bugnotes( $this->issue_id ) );
		} finally {
			version_remove( $t_id );
		}
	}

	public function testInvalidRelatedDataDoesNotPartiallyApplyUpdate(): void {
		$t_id = custom_field_create( uniqid( 'field' ) );
		try {
			custom_field_link( $t_id, 1 );
			$t_field = [ 'id' => $t_id ];
			$this->update( [ 'custom_fields' => [ [ 'field' => $t_field, 'value' => 'Before' ] ] ],
				[ 'group_action' => true ] );
			$this->assertSame( 'Before', custom_field_get_value( $t_id, $this->issue_id ) );
			$t_patch = [
				'summary' => 'Pending',
				'custom_fields' => [ [ 'field' => $t_field, 'value' => 'After' ] ],
				'monitors' => [ [ 'id' => auth_get_current_user_id() ] ],
				'notes' => [ [ 'text' => 'Pending' ] ],
			];
			$this->assertRejected( ERROR_INVALID_FIELD_VALUE, $t_patch + [ 'tags' => [ [] ] ] );
			$this->assertSame( 'Before', custom_field_get_value( $t_id, $this->issue_id ) );
			$this->assertSame( 'Original summary', bug_get_field( $this->issue_id, 'summary' ) );
			$this->assertSame( [], bug_get_monitors( $this->issue_id ) );
			$this->assertSame( 0, bugnote_get_latest_id( $this->issue_id ) );
			$this->update( $t_patch );
			$this->assertSame( 'After', custom_field_get_value( $t_id, $this->issue_id ) );
			$this->assertContainsEquals( auth_get_current_user_id(), bug_get_monitors( $this->issue_id ) );
			$this->assertCount( 1, bugnote_get_all_bugnotes( $this->issue_id ) );
		} finally {
			custom_field_destroy( $t_id );
		}
	}

	public function testFormReplyLogsTimeAndReturnsFeedbackToNew(): void {
		$t_option = 'time_tracking_enabled';
		$t_had_value = config_is_set_in_database( $t_option, ALL_USERS, 1 );
		$t_old = config_get( $t_option, null, ALL_USERS, 1 );
		bug_set_field( $this->issue_id, 'status', FEEDBACK );
		$t_reply = [ 'note' => [ 'text' => 'Details supplied', 'time_tracking' => [ 'duration' => '1:15' ] ] ];
		try {
			config_set( $t_option, OFF, ALL_USERS, 1 );
			$this->assertRejected( ERROR_ACCESS_DENIED, $t_reply, [ 'form' => true ] );
			$this->assertEquals( FEEDBACK, bug_get_field( $this->issue_id, 'status' ) );
			config_set( $t_option, ON, ALL_USERS, 1 );
			$this->update( $t_reply, [ 'form' => true ] );
			$this->assertEquals( NEW_, bug_get_field( $this->issue_id, 'status' ) );
			$this->assertCount( 1, bugnote_get_all_bugnotes( $this->issue_id ) );
			$t_note = bugnote_get_latest_id( $this->issue_id );
			$this->assertEquals( 75, bugnote_get_field( $t_note, 'time_tracking' ) );
		} finally {
			if( $t_had_value ) {
				config_set( $t_option, $t_old, ALL_USERS, 1 );
			} else {
				config_delete( $t_option, ALL_USERS, 1 );
			}
		}
	}

	public function testResolveAsDuplicateLinksIssuesAndMonitorsOriginal(): void {
		$t_options = [ 'form' => true, 'action_type' => BUG_UPDATE_TYPE_CHANGE_STATUS ];
		$t_patch = [ 'status' => [ 'id' => RESOLVED ], 'resolution' => [ 'id' => DUPLICATE ] ];
		$this->assertRejected( ERROR_BUG_DUPLICATE_SELF, $t_patch + [ 'duplicate_id' => $this->issue_id ], $t_options );
		$t_original = bug_copy( $this->issue_id );
		try {
			$this->assertSame( [], bug_get_monitors( $t_original ) );
			$this->update( $t_patch + [ 'duplicate_id' => $t_original ], $t_options );
			$t_link = relationship_get( relationship_exists( $this->issue_id, $t_original ) );
			$this->assertEquals( BUG_DUPLICATE, $t_link->type );
			$this->assertEquals( $this->issue_id, $t_link->src_bug_id );
			$this->assertContainsEquals( auth_get_current_user_id(), bug_get_monitors( $t_original ) );
		} finally {
			bug_delete( $t_original );
		}
	}

	public function testStatusFormCanSetAndClearDueDate(): void {
		$t_options = [ 'form' => true, 'action_type' => BUG_UPDATE_TYPE_CHANGE_STATUS ];
		$this->update( [ 'status' => [ 'id' => FEEDBACK ], 'due_date' => '2030-06-12' ], $t_options );
		$t_bug = bug_get( $this->issue_id );
		$this->assertSame( FEEDBACK, $t_bug->status );
		$this->assertSame( '2030-06-12', date( 'Y-m-d', $t_bug->due_date ) );
		$this->update( [ 'status' => [ 'id' => CONFIRMED ], 'due_date' => '' ], $t_options );
		$this->assertEquals( date_get_null(), bug_get_field( $this->issue_id, 'due_date' ) );
	}

	public function testReplyPreservesExplicitStatusChange(): void {
		bug_set_field( $this->issue_id, 'status', FEEDBACK );
		$this->update( [
			'status' => [ 'id' => CONFIRMED ],
			'notes' => [ [ 'text' => 'Confirmed by reporter' ] ],
		] );
		$this->assertEquals( CONFIRMED, bug_get_field( $this->issue_id, 'status' ) );
		$this->assertCount( 1, bugnote_get_all_bugnotes( $this->issue_id ) );
	}

	public function testReporterCanReopenButCannotEdit(): void {
		$t_name = uniqid( 'reporter' );
		user_create( $t_name, 'password', $t_name . '@localhost.localdomain', REPORTER );
		$t_user = user_get_id_by_name( $t_name );
		$t_previous = current_user_set( $t_user );
		try {
			bug_set_field( $this->issue_id, 'reporter_id', $t_user );
			$this->assertRejected( ERROR_ACCESS_DENIED, [ 'summary' => 'Denied' ] );
			bug_set_field( $this->issue_id, 'status', RESOLVED );
			$t_options = [ 'action_type' => BUG_UPDATE_TYPE_REOPEN, 'form' => true ];
			$this->assertRejected( ERROR_ACCESS_DENIED, [
				'status' => [ 'id' => FEEDBACK ], 'due_date' => '',
			], $t_options );
			$this->assertEquals( 1800000000, bug_get_field( $this->issue_id, 'due_date' ) );
			$this->assertRejected( ERROR_ACCESS_DENIED, [
				'status' => [ 'id' => FEEDBACK ], 'summary' => 'Denied',
			], $t_options );
			$this->assertRejected( ERROR_INVALID_FIELD_VALUE, [ 'status' => [ 'id' => CONFIRMED ] ], $t_options );
			$this->update( [
				'status' => [ 'id' => FEEDBACK ],
				'note' => [ 'text' => 'Still reproducible' ],
			], $t_options );
			$this->assertSame( 'Still reproducible', bugnote_get_text( bugnote_get_latest_id( $this->issue_id ) ) );
			$t_bug = bug_get( $this->issue_id );
			$this->assertSame( 'Original summary', $t_bug->summary );
			$this->assertSame( FEEDBACK, $t_bug->status );
			$this->assertSame( REOPENED, $t_bug->resolution );
		} finally {
			current_user_set( $t_previous );
			user_delete( $t_user );
		}
	}

	public function testUpdaterCanEditOnlyWritableIssues(): void {
		$t_name = uniqid( 'updater' );
		user_create( $t_name, 'password', $t_name . '@localhost.localdomain', UPDATER );
		$t_user = user_get_id_by_name( $t_name );
		$t_previous = auth_get_current_user_id();
		try {
			$this->assertRejected( ERROR_HANDLER_ACCESS_TOO_LOW, [ 'handler' => [ 'id' => $t_user ] ] );
			current_user_set( $t_user );
			$this->update( [ 'summary' => 'Allowed' ] );
			$this->assertRejected( ERROR_ACCESS_DENIED, [ 'sticky' => true ], [ 'form' => true ] );
			$this->assertRejected( ERROR_ACCESS_DENIED, [ 'sticky' => true ], [ 'group_action' => true ] );
			$this->assertEquals( 0, bug_get_field( $this->issue_id, 'sticky' ) );
			bug_set_field( $this->issue_id, 'status', RESOLVED );
			$this->assertRejected( ERROR_BUG_READ_ONLY_ACTION_DENIED,
				[ 'summary' => 'Denied', 'action_type' => BUG_UPDATE_TYPE_REOPEN ] );
			$this->assertSame( 'Allowed', bug_get_field( $this->issue_id, 'summary' ) );
		} finally {
			current_user_set( $t_previous );
			user_delete( $t_user );
		}
	}
}
