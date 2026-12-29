<?php
# MantisBT - A PHP based bugtracking system

# MantisBT is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 2 of the License, or
# (at your option) any later version.
#
# MantisBT is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with MantisBT. If not, see <http://www.gnu.org/licenses/>.

namespace Mantis\tests\rest;

use stdClass;

/**
 * Test issue PATCH requests against a fresh GET of the saved issue.
 * @requires extension curl
 * @group REST
 */
class RestIssueUpdateTest extends RestBase {
	private string $url;
	private stdClass $issue;

	protected function setUp(): void {
		parent::setUp();
		$t_response = $this->builder()->post( '/issues', $this->getIssueToAdd() )->send();
		$this->issue = $this->getJson( $t_response, HTTP_STATUS_CREATED )->issue;
		$this->deleteIssueAfterRun( $this->issue->id );
		$this->url = '/issues/' . $this->issue->id;
	}

	/** Read the saved issue independently of the PATCH response. */
	private function reload(): stdClass {
		$t_response = $this->builder()->get( $this->url )->send();
		return $this->getJson( $t_response )->issues[0];
	}

	/** Check the response identifies the updated issue, then reload it. */
	private function patch( array $p_patch ): stdClass {
		$t_response = $this->builder()->patch( $this->url, $p_patch )->send();
		$this->assertSame( $this->issue->id, $this->getJson( $t_response )->issues[0]->id );
		return $this->reload();
	}

	public function testPartialUpdatePreservesOmittedFields(): void {
		$t_issue = $this->patch( [
			'description' => "First line\nSecond line",
			'steps_to_reproduce' => 'Open the report',
			'additional_information' => 'Mobile only',
			'priority' => [ 'name' => 'high' ],
			'severity' => [ 'id' => MAJOR ],
			'reproducibility' => [ 'name' => 'always' ],
			'sticky' => true,
			'view_state' => [ 'id' => VS_PRIVATE ],
		] );
		$this->assertSame( $this->issue->summary, $t_issue->summary );
		$this->assertSame( 'Open the report', $t_issue->steps_to_reproduce );
		$this->assertSame( 'Mobile only', $t_issue->additional_information );
		$t_issue = $this->patch( [ 'summary' => 'Updated', 'steps_to_reproduce' => '', 'additional_information' => '' ] );
		$this->assertSame( 'Updated', $t_issue->summary );
		$this->assertObjectNotHasProperty( 'steps_to_reproduce', $t_issue );
		$this->assertObjectNotHasProperty( 'additional_information', $t_issue );
		$this->assertSame( "First line\nSecond line", $t_issue->description );
		$this->assertSame( HIGH, $t_issue->priority->id );
		$this->assertSame( MAJOR, $t_issue->severity->id );
		$this->assertSame( REPRODUCIBILITY_ALWAYS, $t_issue->reproducibility->id );
		$this->assertTrue( $t_issue->sticky );
		$this->assertSame( VS_PRIVATE, $t_issue->view_state->id );
		$this->assertSame( $this->issue->category->id, $t_issue->category->id );
	}

	/** @dataProvider providerUnassign */
	public function testUnassign( ?array $p_handler ): void {
		$t_issue = $this->patch( [ 'handler' => [ 'name' => $this->userName ] ] );
		$this->assertEquals( $this->userId, $t_issue->handler->id );
		$this->assertSame( ASSIGNED, $t_issue->status->id );
		$t_issue = $this->patch( [ 'summary' => 'Still assigned' ] );
		$this->assertEquals( $this->userId, $t_issue->handler->id );
		$t_issue = $this->patch( [ 'handler' => $p_handler ] );
		$this->assertObjectNotHasProperty( 'handler', $t_issue );
	}

	public static function providerUnassign(): array {
		return [ 'null' => [ null ], 'zero id' => [ [ 'id' => 0 ] ] ];
	}

	public function testDueDate(): void {
		$t_date = '2030-06-12T11:42:00+00:00';
		$t_issue = $this->patch( [ 'due_date' => $t_date ] );
		$this->assertSame( strtotime( $t_date ), strtotime( $t_issue->due_date ) );
		$t_issue = $this->patch( [ 'priority' => [ 'id' => HIGH ] ] );
		$this->assertSame( strtotime( $t_date ), strtotime( $t_issue->due_date ) );
		$this->assertObjectNotHasProperty( 'due_date', $this->patch( [ 'due_date' => null ] ) );
	}

	public function testResolveWithAssignmentAndNote(): void {
		$t_issue = $this->patch( [
			'status' => [ 'name' => 'resolved' ], 'resolution' => [ 'id' => FIXED ],
			'handler' => [ 'id' => $this->userId ], 'note' => [ 'text' => 'Fixed in the release' ],
		] );
		$this->assertSame( RESOLVED, $t_issue->status->id );
		$this->assertSame( FIXED, $t_issue->resolution->id );
		$this->assertEquals( $this->userId, $t_issue->handler->id );
		$this->assertCount( 1, $t_issue->notes );
		$this->assertSame( 'Fixed in the release', $t_issue->notes[0]->text );
	}

	public function testNoteEditsPreserveOmittedVisibility(): void {
		$t_issue = $this->patch( [ 'notes' => [ [ 'text' => 'Draft', 'view_state' => [ 'id' => VS_PRIVATE ] ] ] ] );
		$t_id = $t_issue->notes[0]->id;
		$t_issue = $this->patch( [ 'notes' => [ [ 'id' => $t_id, 'text' => 'Revised' ] ] ] );
		$this->assertCount( 1, $t_issue->notes );
		$this->assertSame( VS_PRIVATE, $t_issue->notes[0]->view_state->id );
		$t_issue = $this->patch( [ 'notes' => [ [ 'id' => $t_id, 'view_state' => [ 'id' => VS_PUBLIC ] ] ] ] );
		$this->assertSame( VS_PUBLIC, $t_issue->notes[0]->view_state->id );
		$this->assertSame( 'Revised', $t_issue->notes[0]->text );
	}

	public function testTimeTrackingNote(): void {
		$this->skipIfTimeTrackingIsNotEnabled();
		$t_issue = $this->patch( [ 'notes' => [ [ 'text' => 'Initial', 'time_tracking' => [ 'duration' => 75 ] ] ] ] );
		$this->assertSame( '01:15', $t_issue->notes[0]->time_tracking->duration );
		$t_issue = $this->patch( [ 'notes' => [ [
			'id' => $t_issue->notes[0]->id, 'time_tracking' => [ 'duration' => '00:35' ],
		] ] ] );
		$this->assertCount( 1, $t_issue->notes );
		$this->assertSame( '00:35', $t_issue->notes[0]->time_tracking->duration );
		$this->assertSame( 'Initial', $t_issue->notes[0]->text );
	}

	public function testReplaceAndClearTagsAndMonitors(): void {
		$t_name = uniqid( 'monitor' );
		user_create( $t_name, 'password', $t_name . '@localhost.localdomain', REPORTER );
		$t_user = user_get_id_by_name( $t_name );
		$t_tags = [];
		try {
			auth_attempt_script_login( $this->userName, $this->password );
			$t_tags[] = tag_create( uniqid( 'first' ) );
			$t_second = uniqid( 'second' );
			$t_tags[] = tag_create( $t_second );
			$t_issue = $this->patch( [
				'tags' => [ [ 'id' => $t_tags[0] ] ], 'monitors' => [ [ 'id' => $this->userId ] ],
			] );
			$this->assertEquals( [ $t_tags[0] ], array_column( $t_issue->tags, 'id' ) );
			$this->assertEquals( [ $this->userId ], array_column( $t_issue->monitors, 'id' ) );
			$this->patch( [ 'tags' => [ [ 'name' => $t_second ] ], 'monitors' => [ [ 'id' => $t_user ] ] ] );
			$t_issue = $this->patch( [ 'summary' => 'Keep both lists' ] );
			$this->assertEquals( [ $t_tags[1] ], array_column( $t_issue->tags, 'id' ) );
			$this->assertEquals( [ $t_user ], array_column( $t_issue->monitors, 'id' ) );
			$t_issue = $this->patch( [ 'tags' => [], 'monitors' => [] ] );
			$this->assertObjectNotHasProperty( 'tags', $t_issue );
			$this->assertObjectNotHasProperty( 'monitors', $t_issue );
		} finally {
			foreach( $t_tags as $t_tag ) {
				tag_delete( $t_tag );
			}
			user_delete( $t_user );
		}
	}

	public function testCustomFieldByNameAndInvalidValueById(): void {
		$t_name = uniqid( 'field' );
		$t_id = custom_field_create( $t_name );
		try {
			custom_field_link( $t_id, $this->getProjectId() );
			$t_issue = $this->patch( [ 'custom_fields' => [ [ 'field' => [ 'name' => $t_name ], 'value' => 'Saved' ] ] ] );
			$t_fields = array_column( $t_issue->custom_fields, 'field' );
			$t_index = array_search( $t_id, array_column( $t_fields, 'id' ) );
			$this->assertNotFalse( $t_index );
			$this->assertSame( 'Saved', $t_issue->custom_fields[$t_index]->value );
			$t_response = $this->builder()->patch( $this->url, [
				'summary' => 'Rejected',
				'custom_fields' => [ [
					'field' => [ 'id' => $t_id ],
					'value' => str_repeat( 'x', DB_FIELD_SIZE_CF_DEFAULT_VALUE + 1 ),
				] ],
			] )->send();
			$this->assertEquals( ERROR_FIELD_TOO_LONG, $this->getJson( $t_response, HTTP_STATUS_BAD_REQUEST )->code );
			$t_issue = $this->reload();
			$this->assertSame( $this->issue->summary, $t_issue->summary );
			$this->assertSame( 'Saved', $t_issue->custom_fields[$t_index]->value );
		} finally {
			custom_field_destroy( $t_id );
		}
	}

	/** @dataProvider providerInvalidPatch */
	public function testRejectedPatch( array $p_patch, int $p_status, int $p_code ): void {
		$t_response = $this->builder()->patch( $this->url, $p_patch + [
			'summary' => 'Rejected', 'notes' => [ [ 'text' => 'Pending' ] ],
			'monitors' => [ [ 'id' => $this->userId ] ],
		] )->send();
		$this->assertEquals( $p_code, $this->getJson( $t_response, $p_status )->code );
		$t_issue = $this->reload();
		$this->assertSame( $this->issue->summary, $t_issue->summary );
		$this->assertSame( $this->issue->project->id, $t_issue->project->id );
		$this->assertObjectNotHasProperty( 'notes', $t_issue );
		$this->assertObjectNotHasProperty( 'monitors', $t_issue );
	}

	public static function providerInvalidPatch(): array {
		return [
			'project' => [ [ 'project' => [ 'id' => -1 ] ], HTTP_STATUS_BAD_REQUEST, ERROR_INVALID_FIELD_VALUE ],
			'handler' => [ [ 'handler' => [ 'id' => 99999999 ] ], HTTP_STATUS_NOT_FOUND, ERROR_USER_BY_ID_NOT_FOUND ],
			'version' => [ [ 'version' => [ 'id' => 99999999 ] ], HTTP_STATUS_BAD_REQUEST, ERROR_INVALID_FIELD_VALUE ],
			'resolution' => [ [ 'resolution' => [ 'id' => FIXED ] ], HTTP_STATUS_BAD_REQUEST, ERROR_INVALID_RESOLUTION ],
			'invalid tag' => [ [ 'tags' => [ [] ] ], HTTP_STATUS_BAD_REQUEST, ERROR_INVALID_FIELD_VALUE ],
		];
	}

	/** @dataProvider providerDeniedUpdate */
	public function testDeniedUpdate( int $p_level, int $p_status, int $p_error ): void {
		$t_name = uniqid( 'patch' );
		user_create( $t_name, 'password', $t_name . '@localhost.localdomain', $p_level );
		$t_user = user_get_id_by_name( $t_name );
		try {
			if( $p_status == RESOLVED ) {
				$this->patch( [ 'status' => [ 'id' => RESOLVED ], 'resolution' => [ 'id' => FIXED ] ] );
			}
			$t_response = $this->builder()->patch( $this->url, [ 'summary' => 'Denied' ] )->impersonate( $t_name )->send();
			$this->assertEquals( $p_error, $this->getJson( $t_response, HTTP_STATUS_FORBIDDEN )->code );
			$t_issue = $this->reload();
			$this->assertSame( $this->issue->summary, $t_issue->summary );
			$this->assertSame( $p_status, $t_issue->status->id );
		} finally {
			user_delete( $t_user );
		}
	}

	public static function providerDeniedUpdate(): array {
		return [
			'reporter' => [ REPORTER, NEW_, ERROR_ACCESS_DENIED ],
			'read-only' => [ UPDATER, RESOLVED, ERROR_BUG_READ_ONLY_ACTION_DENIED ],
		];
	}
}
