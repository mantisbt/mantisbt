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
 * Mantis Webservice Tests
 *
 * @package Tests
 * @subpackage UnitTests
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 *
 * @noinspection PhpUndefinedMethodInspection Ignoring mc_* methods
 */

namespace Mantis\tests\soap;

use SoapFault;
use stdClass;

/**
 * Test fixture for issue update webservice methods.
 *
 * @requires extension soap
 * @group SOAP
 */
class IssueUpdateTest extends SoapBase {
	/**
	 * @var mixed Saved status workflow configuration, or false if unset.
	 */
	private $savedStatusWorkflow = null;

	/**
	 * @var bool Whether the status workflow configuration was saved.
	 */
	private bool $statusWorkflowSaved = false;

	/**
	 * Restore the status workflow configuration after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if( $this->statusWorkflowSaved ) {
			$this->restoreConfig( 'status_enum_workflow', $this->savedStatusWorkflow );
		}

		parent::tearDown();
	}

	/** Create an issue and fetch the full SOAP object for a read-modify-write cycle. */
	private function createIssueForUpdate(): stdClass {
		$t_id = $this->client->mc_issue_add( $this->userName, $this->password, $this->getIssueToAdd() );
		$this->deleteAfterRun( $t_id );
		return $this->client->mc_issue_get( $this->userName, $this->password, $t_id );
	}

	/** Check the SOAP return value and reload the issue from the server. */
	private function updateAndReload( stdClass $p_issue ): stdClass {
		$t_result = $this->client->mc_issue_update( $this->userName, $this->password, $p_issue->id, $p_issue );
		$this->assertTrue( $t_result );
		return $this->client->mc_issue_get( $this->userName, $this->password, $p_issue->id );
	}

	public function testUpdateExtendedText(): void {
		$t_issue = $this->createIssueForUpdate();
		$t_issue->description = "First line\nSecond line";
		$t_issue->steps_to_reproduce = 'Open the report';
		$t_issue->additional_information = 'Mobile only';
		$t_saved = $this->updateAndReload( $t_issue );
		$this->assertSame( $t_issue->steps_to_reproduce, $t_saved->steps_to_reproduce );
		$this->assertSame( $t_issue->additional_information, $t_saved->additional_information );
		$t_saved->steps_to_reproduce = '';
		unset( $t_saved->additional_information );
		$t_updated = $this->updateAndReload( $t_saved );
		$this->assertFalse( isset( $t_updated->steps_to_reproduce ) );
		$this->assertSame( $t_issue->description, $t_updated->description );
		$this->assertSame( $t_issue->additional_information, $t_updated->additional_information );
	}

	public function testResolveWithAssignmentAndNote(): void {
		$t_issue = $this->createIssueForUpdate();
		$t_issue->handler = $t_issue->reporter;
		$t_issue->status = [ 'name' => 'resolved' ];
		$t_issue->resolution = [ 'id' => FIXED ];
		$t_issue->notes = [ [ 'text' => 'Fixed in the release' ] ];
		$t_saved = $this->updateAndReload( $t_issue );
		$this->assertEquals( RESOLVED, $t_saved->status->id );
		$this->assertEquals( FIXED, $t_saved->resolution->id );
		$this->assertEquals( $t_issue->reporter->id, $t_saved->handler->id );
		$this->assertCount( 1, $t_saved->notes );
		$this->assertSame( 'Fixed in the release', $t_saved->notes[0]->text );
	}

	public function testCustomFieldRejectsInvalidReplacement(): void {
		$t_name = uniqid( 'field' );
		$t_id = custom_field_create( $t_name );
		try {
			custom_field_link( $t_id, $this->getProjectId() );
			$t_issue = $this->createIssueForUpdate();
			$t_issue->custom_fields = [ [ 'field' => [ 'id' => $t_id ], 'value' => 'Saved' ] ];
			$t_saved = $this->updateAndReload( $t_issue );
			$t_fields = array_column( $t_saved->custom_fields, 'field' );
			$t_index = array_search( $t_name, array_column( $t_fields, 'name' ), true );
			$this->assertNotFalse( $t_index );
			$this->assertSame( 'Saved', $t_saved->custom_fields[$t_index]->value );
			$t_saved->summary = 'Rejected';
			$t_saved->custom_fields[$t_index]->value = str_repeat( 'x', DB_FIELD_SIZE_CF_DEFAULT_VALUE + 1 );
			try {
				$this->client->mc_issue_update( $this->userName, $this->password, $t_issue->id, $t_saved );
				$this->fail( 'Invalid custom field accepted' );
			} catch( SoapFault $e ) {
				$this->assertStringContainsString( $t_name, $e->getMessage() );
			}
			$t_updated = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue->id );
			$this->assertSame( $t_issue->summary, $t_updated->summary );
			$this->assertSame( 'Saved', $t_updated->custom_fields[$t_index]->value );
		} finally {
			custom_field_destroy( $t_id );
		}
	}

	/** @dataProvider providerInvalidReference */
	public function testInvalidReferenceLeavesIssueUnchanged( string $p_field, $p_value, string $p_message ): void {
		$t_issue = $this->createIssueForUpdate();
		$t_update = clone $t_issue;
		$t_update->summary = 'Rejected';
		$t_update->notes = [ [ 'text' => 'Pending' ] ];
		$t_update->monitors = [ [ 'id' => $t_issue->reporter->id ] ];
		$t_update->$p_field = $p_value;
		try {
			$this->client->mc_issue_update( $this->userName, $this->password, $t_issue->id, $t_update );
			$this->fail( 'Invalid reference accepted' );
		} catch( SoapFault $e ) {
			$this->assertStringEndsWith( 'Client', $e->faultcode );
			$this->assertStringContainsString( $p_message, $e->getMessage() );
		}
		$t_saved = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue->id );
		$this->assertSame( $t_issue->summary, $t_saved->summary );
		$this->assertEquals( $t_issue->project->id, $t_saved->project->id );
		$this->assertObjectNotHasProperty( 'notes', $t_saved );
		$this->assertCount( 0, $t_saved->monitors );
	}

	public static function providerInvalidReference(): array {
		return [
			'project' => [ 'project', [ 'id' => -1 ], 'Use Move' ],
			'handler' => [ 'handler', [ 'id' => 99999999 ], 'User with id' ],
			'category' => [ 'category', 'Non-existent category', 'Category' ],
			'version' => [ 'version', 'Non-existent version', 'Version' ],
			'tag after valid note and monitor' => [ 'tags', [ [ 'id' => 99999999 ] ], 'Tag' ],
		];
	}

	/** @dataProvider providerDeniedUpdate */
	public function testDeniedUpdate( int $p_level, int $p_status, string $p_message ): void {
		$t_issue = $this->createIssueForUpdate();
		if( $p_status == RESOLVED ) {
			$t_issue->status = [ 'id' => RESOLVED ];
			$t_issue->resolution = [ 'id' => FIXED ];
			$t_issue = $this->updateAndReload( $t_issue );
		}
		$t_name = uniqid( 'soap' );
		$t_password = bin2hex( random_bytes( 12 ) );
		user_create( $t_name, $t_password, $t_name . '@localhost.localdomain', $p_level );
		try {
			$t_update = $this->client->mc_issue_get( $t_name, $t_password, $t_issue->id );
			$t_update->summary = 'Denied';
			try {
				$this->client->mc_issue_update( $t_name, $t_password, $t_issue->id, $t_update );
				$this->fail( 'Restricted update accepted' );
			} catch( SoapFault $e ) {
				$this->assertStringEndsWith( 'Client', $e->faultcode );
				$this->assertStringContainsString( $p_message, $e->getMessage() );
			}
			$t_saved = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue->id );
			$this->assertSame( $t_issue->summary, $t_saved->summary );
			$this->assertEquals( $p_status, $t_saved->status->id );
		} finally {
			user_delete( user_get_id_by_name( $t_name ) );
		}
	}

	public static function providerDeniedUpdate(): array {
		return [
			'reporter' => [ REPORTER, NEW_, 'Access denied' ],
			'read-only' => [ UPDATER, RESOLVED, 'read-only' ],
		];
	}

	/**
	 * A test case that tests the following:
	 * 1. Ability to create an issue with only the mandatory parameters.
	 * 2. Ability to retrieve the issue just added.
	 * 3. Ability to modify the summary of the retrieved issue and update it in MantisBT.
	 * 4. Ability to delete the issue.
	 *
	 * @return void
	 */
	public function testUpdateSummaryBasedOnPreviousGet() {
		$t_issue_to_add = $this->getIssueToAdd();

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_created_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_summary_update = $t_issue_to_add['summary'] . ' - updated';

		$t_issue_to_update = $t_created_issue;
		$t_issue_to_update->summary = $t_summary_update;

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_to_update );

		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue = $t_updated_issue;

		# explicitly specified fields
		$this->assertEquals( $t_issue_to_add['category'], $t_issue->category );
		$this->assertEquals( $t_summary_update, $t_issue->summary );
		$this->assertEquals( $t_issue_to_add['description'], $t_issue->description );
		$this->assertEquals( $t_issue_to_add['project']['id'], $t_issue->project->id );

		# defaulted fields
		$this->assertEquals( $t_issue_id, $t_issue->id );
		$this->assertEquals( 10, $t_issue->view_state->id );
		$this->assertEquals( 'public', $t_issue->view_state->name );
		$this->assertEquals( 30, $t_issue->priority->id );
		$this->assertEquals( 'normal', $t_issue->priority->name );
		$this->assertEquals( 50, $t_issue->severity->id );
		$this->assertEquals( 'minor', $t_issue->severity->name );
		$this->assertEquals( 10, $t_issue->status->id );
		$this->assertEquals( 'new', $t_issue->status->name );
		$this->assertEquals( $this->userName, $t_issue->reporter->name );
		$this->assertEquals( 70, $t_issue->reproducibility->id );
		$this->assertEquals( 'have not tried', $t_issue->reproducibility->name );
		$this->assertEquals( 0, $t_issue->sponsorship_total );

		if( $this->client->mc_config_get_string( $this->userName, $this->password, 'enable_projection' ) ) {
			$this->assertEquals( 10, $t_issue->projection->id );
			$this->assertEquals( 'none', $t_issue->projection->name );
		} else {
			$this->assertFalse( isset( $t_issue->projection ) );
		}

		if( $this->client->mc_config_get_string( $this->userName, $this->password, 'enable_eta' ) ) {
			$this->assertEquals( 10, $t_issue->eta->id );
			$this->assertEquals( 'none', $t_issue->eta->name );
		} else {
			$this->assertFalse( isset( $t_issue->eta ) );
		}

		$this->assertEquals( 10, $t_issue->resolution->id );
		$this->assertEquals( 'open', $t_issue->resolution->name );
	}

	/** Unlike REST PATCH, a full SOAP update clears omitted versions. */
	public function testUpdateClearsOmittedVersions(): void {
		$t_name = uniqid( 'release' );
		$t_version_id = $this->client->mc_project_version_add( $this->userName, $this->password, [
			'project_id' => $this->getProjectId(), 'name' => $t_name, 'released' => true,
			'description' => 'Test release', 'obsolete' => false, 'date_order' => date( 'c' ),
		] );
		$this->deleteVersionAfterRun( $t_version_id );
		$t_fields = [ 'version', 'target_version', 'fixed_in_version' ];
		$t_issue = $this->getIssueToAdd();
		$t_id = $this->client->mc_issue_add( $this->userName, $this->password,
			$t_issue + array_fill_keys( $t_fields, $t_name ) );
		$this->deleteAfterRun( $t_id );
		$t_created = $this->client->mc_issue_get( $this->userName, $this->password, $t_id );
		foreach( $t_fields as $t_field ) {
			$this->assertSame( $t_name, $t_created->$t_field, $t_field );
		}

		$this->client->mc_issue_update( $this->userName, $this->password, $t_id, $t_issue );
		$t_updated = $this->client->mc_issue_get( $this->userName, $this->password, $t_id );
		foreach( $t_fields as $t_field ) {
			$this->assertFalse( isset( $t_updated->$t_field ), $t_field );
		}
	}

	/**
	 * A test case that tests the following:
	 * 1. Ability to create an issue with only the mandatory parameters.
	 * 2. Ability to update the summary of the issue while only supplying the mandatory fields.
	 * 3. Ability to delete the issue.
	 *
	 * @return void
	 */
	public function testUpdateSummaryBasedOnMandatoryFields() {
		$t_issue_to_add = $this->getIssueToAdd();

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue_to_update = $this->getIssueToAdd();
		$t_issue_to_update['sticky'] = true;

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_to_update );

		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue = $t_updated_issue;

		# explicitly specified fields
		$this->assertEquals( $t_issue_to_update['category'], $t_issue->category );
		$this->assertEquals( $t_issue_to_update['summary'], $t_issue->summary );
		$this->assertEquals( $t_issue_to_update['description'], $t_issue->description );
		$this->assertEquals( $t_issue_to_update['project']['id'], $t_issue->project->id );
		$this->assertEquals( $t_issue_to_update['sticky'], $t_issue->sticky );

		# defaulted fields
		$this->assertEquals( $t_issue_id, $t_issue->id );
		$this->assertEquals( 10, $t_issue->view_state->id );
		$this->assertEquals( 'public', $t_issue->view_state->name );
		$this->assertEquals( 30, $t_issue->priority->id );
		$this->assertEquals( 'normal', $t_issue->priority->name );
		$this->assertEquals( 50, $t_issue->severity->id );
		$this->assertEquals( 'minor', $t_issue->severity->name );
		$this->assertEquals( 10, $t_issue->status->id );
		$this->assertEquals( 'new', $t_issue->status->name );
		$this->assertEquals( $this->userName, $t_issue->reporter->name );
		$this->assertEquals( 70, $t_issue->reproducibility->id );
		$this->assertEquals( 'have not tried', $t_issue->reproducibility->name );
		$this->assertEquals( 0, $t_issue->sponsorship_total );

		if( $this->client->mc_config_get_string( $this->userName, $this->password, 'enable_projection' ) ) {
			$this->assertEquals( 10, $t_issue->projection->id );
			$this->assertEquals( 'none', $t_issue->projection->name );
		} else {
			$this->assertFalse( isset( $t_issue->projection ) );
		}

		if( $this->client->mc_config_get_string( $this->userName, $this->password, 'enable_eta' ) ) {
			$this->assertEquals( 10, $t_issue->eta->id );
			$this->assertEquals( 'none', $t_issue->eta->name );
		} else {
			$this->assertFalse( isset( $t_issue->eta ) );
		}

		$this->assertEquals( 10, $t_issue->resolution->id );
		$this->assertEquals( 'open', $t_issue->resolution->name );
	}

	/**
	 * Tests that summary length validation on update counts characters,
	 * not bytes. A 128-character multibyte string should succeed even
	 * though it exceeds 128 bytes, while 129 characters should fail.
	 *
	 * @return void
	 */
	public function testUpdateIssueWithTooLongSummary() {
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->assertGreaterThan( 0, $t_issue_id );
		$this->deleteAfterRun( $t_issue_id );

		# 128 multi-byte characters = 384 bytes in UTF-8, but only 128 characters
		$t_issue_to_update = $this->getIssueToAdd();
		$t_issue_to_update['summary'] = str_repeat( "\xE4\xB8\x96", DB_FIELD_SIZE_BUG_SUMMARY );
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_to_update );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertEquals( $t_issue_to_update['summary'], $t_issue->summary );

		# 129 multi-byte characters should fail
		$t_issue_to_update['summary'] = str_repeat( "\xE4\xB8\x96", DB_FIELD_SIZE_BUG_SUMMARY + 1 );

		$this->expectException( SoapFault::class );
		$this->expectExceptionMessageMatches(
			'/Field "summary" exceeds maximum length ' . DB_FIELD_SIZE_BUG_SUMMARY . '\./'
		);
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_to_update );
	}

	/**
	 * This test case tests the following:
	 * 1. Creation of an issue.
	 * 2. Adding a note to the issue.
	 * 3. Getting the issue and calling update - making sure the note is not duplicated.
	 * 4. Getting the issue, adding a new note and making sure that the first is not duplicated, but second is added.
	 * 5. Adding a new note without reposting the earlier ones.
	 * 6. Deleting the issue.
	 *
	 * @return void
	 */
	public function testUpdateWithNewNote() {
		# Create a test issue with one note
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );
		$this->deleteAfterRun( $t_issue_id );
		$t_note_data = array(
			'text' => 'first note',
		);
		$this->client->mc_issue_note_add( $this->userName, $this->password, $t_issue_id, $t_note_data );
		$t_issue_with_note = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertCount( 1, $t_issue_with_note->notes, "Issue has one note" );

		# Update the issue just retrieved without changing it
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_with_note );
		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertCount( 1, $t_updated_issue->notes, "Note has not been duplicated" );

		# Add a second note with time tracking
		$t_issue_with_one_new_note = $t_updated_issue;
		$t_issue_with_one_new_note->notes[] = array(
			'text' => 'second note',
			'note_type' => TIME_TRACKING,
			'time_tracking' => 60
		);
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_with_one_new_note );
		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertCount( 2, $t_updated_issue->notes, "New note has been added" );
		$t_new_note = $t_updated_issue->notes[1];
		$this->assertEquals( 'second note', $t_new_note->text );
		$this->assertEquals( TIME_TRACKING, $t_new_note->note_type );
		$this->assertEquals( 60, $t_new_note->time_tracking );

		# Add a 3rd note without reposting the first two
		$t_issue_with_one_new_note->notes = [ [
			'text' => 'third note'
		] ];
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_with_one_new_note );
		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 3, $t_updated_issue->notes, "A new note has been added" );
		$t_new_note = $t_updated_issue->notes[2];
		$this->assertEquals( 'third note', $t_new_note->text );
	}

	/**
	 * This issue tests the following:
	 * 1. Retrieving all the administrator users, and verifying only one is present
	 * 2. Creating an issue
	 * 3. Retrieving the issue after it is created
	 * 4. Updating the issue to add a handler
	 * 5. Verifying that the correct handler is passed
	 * 6. Deleting the issue
	 *
	 * @return void
	 */
	public function testUpdateIssueWithHandler() {
		$t_admin_users = $this->client->mc_project_get_users( $this->userName, $this->password, $this->getProjectId(), 90 );

		$this->assertNotEmpty( $t_admin_users, 'count(adminUsers) >= 1' );

		$t_issue_to_add = $this->getIssueToAdd();

		$t_admin_user = $t_admin_users[0];

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue->handler = $t_admin_user;

		$t_updated_issue = $this->updateAndReload( $t_issue );
		$this->assertEquals( $t_admin_user->id, $t_updated_issue->handler->id, 'handler.id' );
		$t_updated_issue->handler = [ 'id' => NO_USER ];
		$this->assertFalse( isset( $this->updateAndReload( $t_updated_issue )->handler ) );
	}

	/**
	 * This issue tests the following
	 *
	 * 1. Creating an issue
	 * 2. Retrieving the issue
	 * 3. Updating the issue with a new date
	 * 4. Re-retrieving the issue
	 * 5. Validating the value of the due date
	 *
	 * @return void
	 * @throws \DateMalformedStringException|\Exception
	 */
	public function testUpdateIssueDueDate() {
		$this->skipIfDueDateIsNotEnabled();

		$t_date = '2015-10-29T12:59:14+00:00';
		$t_issue_to_add = $this->getIssueToAdd();

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue->due_date = $t_date;

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );

		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertEquals( $this->dateToUTC( $t_date ), $this->dateToUTC( $t_updated_issue->due_date ), 'due_date' );
	}

	/**
	 * This issue tests the following
	 *
	 * 1. Creating an issue with no category
	 * 2. Updating the issue to unset the category
	 * 3. Retrieving the issue
	 * 4. Verifying that the category is empty.
	 *
	 * @return void
	 */
	public function testUpdateBugWithNoCategory() {
		$this->skipIfAllowNoCategoryIsDisabled();

		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue_to_update = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		unset ( $t_issue_to_update->category );

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue_to_update );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertEquals( '', $t_issue->category, 'category' );
	}

	/**
	 * This test case tests the following:
	 * 1. Creation of an issue.
	 * 2. Updating the issue with a time tracking note
	 * 3. Verifying that the time tracking note on the issue is preseved
	 * 4. Deleting the issue.
	 *
	 * @return void
	 */
	public function testUpdateWithTimeTrackingNote() {
		$this->skipIfTimeTrackingIsNotEnabled();

		$t_issue_to_add = $this->getIssueToAdd();

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue->notes = array(
			array (
				'text' => 'first note',
				'time_tracking' => '30'
			)
		);

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );

		$t_issue_with_note = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertCount( 1, $t_issue_with_note->notes );

		$this->assertEquals( 30, $t_issue_with_note->notes[0]->time_tracking );
	}

	/**
	 * Updating an existing note without specifying its view state must not
	 * change the view state, while an explicit view state is still applied.
	 *
	 * @return void
	 */
	public function testUpdateNoteKeepsViewStateIfNotSpecified() {
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );
		$this->deleteAfterRun( $t_issue_id );

		$t_note_id = $this->client->mc_issue_note_add( $this->userName, $this->password, $t_issue_id, array(
			'text' => 'private note',
			'view_state' => array( 'id' => VS_PRIVATE ),
		) );

		# Update the note text only, without a view state
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$t_issue->notes = array(
			array(
				'id' => $t_note_id,
				'text' => 'private note, edited',
			)
		);
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 1, $t_issue->notes );
		$this->assertEquals( 'private note, edited', $t_issue->notes[0]->text );
		$this->assertEquals( VS_PRIVATE, $t_issue->notes[0]->view_state->id, 'View state is unchanged' );

		# Explicitly changing the view state still works
		$t_issue->notes = array(
			array(
				'id' => $t_note_id,
				'view_state' => array( 'id' => VS_PUBLIC ),
			)
		);
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertEquals( VS_PUBLIC, $t_issue->notes[0]->view_state->id, 'View state has been changed' );
	}


	/**
	 * Adding REMINDER notes is not supported.
	 *
	 * A regular BUGNOTE should be created instead.
	 *
	 * @return void
	 */
	public function testUpdateWithReminderNote() {
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );
		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue->notes = array(
			array (
				'text' => 'first note',
				'note_type' => REMINDER,
				'note_attr' => '|1|',
			)
		);
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_updated_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertCount( 1, $t_updated_issue->notes, "A new note has been added" );
		$t_new_note = $t_updated_issue->notes[0];
		$this->assertEquals( BUGNOTE, $t_new_note->note_type, "Note created as BUGNOTE, not REMINDER" );
		$this->assertNotEquals( '|1|', $t_new_note->note_attr, "Note attributes were not set" );
	}

	/**
	 * This test case tests the following:
	 * 1. Creation of an issue.
	 * 2. Updating the issue with rare fields
	 * 3. Getting the issue
	 * 4. Verifying that the rare field values are preserved
	 * 5. Deleting the issue.
	 *
	 * @return void
	 */
	public function testUpdateWithRareFields() {
		if( !$this->client->mc_config_get_string( $this->userName, $this->password, 'enable_product_build' ) ) {
			$this->markTestSkipped( 'Product build is not enabled' );
		}

		if( !$this->client->mc_config_get_string( $this->userName, $this->password, 'allow_freetext_in_profile_fields' ) ) {
			$this->markTestSkipped( '`allow_freetext_in_profile_fields` is not enabled' );
		}

		$t_issue_to_add = $this->getIssueToAdd();

		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );

		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$t_issue->build = 'build';
		$t_issue->platform = 'platform';
		$t_issue->os_build = 'os_build';
		$t_issue->os = 'os';

		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );

		$t_retrieved_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		$this->assertEquals( 'build', $t_retrieved_issue->build );
		$this->assertEquals( 'platform', $t_retrieved_issue->platform );
		$this->assertEquals( 'os', $t_retrieved_issue->os );
		$this->assertEquals( 'os_build', $t_retrieved_issue->os_build );
	}

	/**
	 * Tests for updating Tags on issues.
	 *
	 * @return void
	 */
	public function testUpdateWithTagOperations() {
		# initialise tags
		$t_tag_id1 = $this->client->mc_tag_add( $this->userName, $this->password, array(
			'name' => 'IssueUpdateTest.testUpdateWithTagAdditions'
		) );
		$this->deleteTagAfterRun( $t_tag_id1 );

		$t_tag_id2 = $this->client->mc_tag_add( $this->userName, $this->password, array(
			'name' => 'IssueUpdateTest.testUpdateWithTagAdditions2'
		) );
		$this->deleteTagAfterRun( $t_tag_id2 );

		$t_tag1 = new stdClass();
		$t_tag1->id = $t_tag_id1;

		$t_tag2 = new stdClass();
		$t_tag2->id = $t_tag_id2;

		# create issue
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );
		$this->deleteAfterRun( $t_issue_id );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );

		# update from 0 to 2 tags -> test attaching tags
		$t_issue->tags = array ( $t_tag1, $t_tag2 );
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 2, $t_issue->tags );

		# update from 2 to 1 tags -> test partially detaching tags
		$t_issue->tags = array ( $t_tag1 );
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 1, $t_issue->tags );

		# update from 1 to 2 tags -> test partially attaching tags
		$t_issue->tags = array ( $t_tag1, $t_tag2 );
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 2, $t_issue->tags );

		# update from 2 to 0 tags -> test detaching tags
		$t_issue->tags = array();
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 0, $t_issue->tags );
	}

	/**
	 * Tests for updating Monitors on issues.
	 *
	 * @return void
	 */
	public function testUpdateWithMonitors() {
		# create issue
		$t_issue_to_add = $this->getIssueToAdd();
		$t_issue_id = $this->client->mc_issue_add( $this->userName, $this->password, $t_issue_to_add );
		$this->deleteAfterRun( $t_issue_id );

		# fresh issue -> no monitors exist
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 0, $t_issue->monitors );

		# update with this user as monitor -> should be added
		$t_issue->monitors = array ( array ( 'id' => $this->userId));
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 1, $t_issue->monitors );
		$this->assertEquals( $this->userId, $t_issue->monitors[0]->id );

		# update with same monitor list -> should be preserved
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 1, $t_issue->monitors );
		$this->assertEquals( $this->userId, $t_issue->monitors[0]->id );

		# update with empty monitor list -> should be removed
		$t_issue->monitors = array();
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertCount( 0, $t_issue->monitors );
	}

	/**
	 * Verify that SOAP issue updates enforce configured workflow transitions.
	 *
	 * @return void
	 */
	public function testUpdateStatusEnforcesWorkflow() {
		$this->savedStatusWorkflow = $this->setConfig( 'status_enum_workflow', array(
			NEW_ => FEEDBACK . ':feedback',
		) );
		$this->statusWorkflowSaved = true;

		$t_issue_id = $this->client->mc_issue_add(
			$this->userName,
			$this->password,
			$this->getIssueToAdd()
		);
		$this->deleteAfterRun( $t_issue_id );

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$t_issue->status = array( 'id' => ACKNOWLEDGED );

		try {
			$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
			$this->fail( 'Disallowed status transition should fail.' );
		} catch( SoapFault $e ) {
			$this->assertStringContainsString(
				"Status transition from 'new' (10) to 'acknowledged' (30) is not allowed.",
				$e->getMessage()
			);
		}

		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertEquals( NEW_, $t_issue->status->id );

		$t_issue->status = array( 'id' => FEEDBACK );
		$this->client->mc_issue_update( $this->userName, $this->password, $t_issue_id, $t_issue );
		$t_issue = $this->client->mc_issue_get( $this->userName, $this->password, $t_issue_id );
		$this->assertEquals( FEEDBACK, $t_issue->status->id );
	}
}
