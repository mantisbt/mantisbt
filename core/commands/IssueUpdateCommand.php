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

require_api( 'access_api.php' );
require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'bugnote_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'custom_field_api.php' );
require_api( 'date_api.php' );
require_api( 'email_api.php' );
require_api( 'error_api.php' );
require_api( 'event_api.php' );
require_api( 'helper_api.php' );
require_api( 'lang_api.php' );
require_api( 'profile_api.php' );
require_api( 'relationship_api.php' );
require_api( 'sponsorship_api.php' );
require_api( 'tag_api.php' );
require_api( 'user_api.php' );
require_api( 'utility_api.php' );
require_api( 'version_api.php' );

global $g_absolute_path;
require_once( $g_absolute_path . 'api/soap/mc_api.php' );

use Mantis\Exceptions\ClientException;

/**
 * Update query.issue_id with the supplied REST issue fields only.
 * Payload may include custom_fields, tags, monitors, notes or a single note.
 * Options: form and group_action identify native custom field values;
 * action_type and last_updated describe the web form, webservice enforces
 * API access, mute suppresses the issue notification, and skip_moderation
 * applies to new API notes. Returns issue_id like IssueAddCommand.
 */
class IssueUpdateCommand extends Command {
	private int $issue_id;
	private int $project_id;
	private int $user_id;
	private BugData $old_bug_data;
	private BugData $bug_data;
	private bool $closing;
	private bool $resolving;
	private bool $reopening;
	private ?BugnoteData $note = null;
	private array $custom_fields = [];
	private ?MonitorAddCommand $monitor_add = null;
	private array $monitor_removals = [];
	private array $note_changes = [];
	private array $tag_commands = [];

	/** Validate the entire patch before changing the issue or its related data. */
	protected function validate(): void {
		$this->issue_id = helper_parse_issue_id( $this->query( 'issue_id' ) );
		$this->user_id = auth_get_current_user_id();
		$this->old_bug_data = bug_get( $this->issue_id, true );
		$this->project_id = $this->old_bug_data->project_id;
		$this->project_push_current( $this->project_id );
		$this->bug_data = clone $this->old_bug_data;
		$this->validate_access();

		if( $this->option( 'last_updated', $this->bug_data->last_updated ) != $this->bug_data->last_updated ) {
			throw new ClientException( 'Issue updated by another user', ERROR_BUG_CONFLICTING_EDIT );
		}
		$t_id = $this->payload( 'id', $this->issue_id );
		if( !is_numeric( $t_id ) || $t_id != $this->issue_id ) {
			throw new ClientException( 'Issue id mismatch', ERROR_INVALID_FIELD_VALUE, [ 'id' ] );
		}
		foreach( [ 'project', 'category', 'version', 'target_version', 'fixed_in_version', 'view_state' ] as $t_key ) {
			$t_ref = $this->payload( $t_key );
			if( ( isset( $t_ref['name'] ) && !is_string( $t_ref['name'] ) )
				|| ( isset( $t_ref['id'] ) && !is_numeric( $t_ref['id'] ) )
			) {
				throw new ClientException( 'Invalid reference', ERROR_INVALID_FIELD_VALUE, [ $t_key ] );
			}
		}
		$t_project = $this->payload( 'project' );
		if( $t_project !== null && mci_get_project_id( $t_project ) != $this->project_id ) {
			throw new ClientException( 'Use Move to change project', ERROR_INVALID_FIELD_VALUE, [ 'project' ] );
		}

		$this->validate_fields();
		$this->validate_users();
		$this->validate_versions();
		$this->validate_workflow();

		# Nested notes need the assignment status to decide whether to reassign on feedback.
		$t_old = $this->old_bug_data;
		$t_bug = $this->bug_data;
		$t_bug->status = bug_get_status_for_assign( $t_old->handler_id, $t_bug->handler_id, $t_old->status, $t_bug->status );
		$this->validate_note();
		$this->validate_related();
		$t_bug->validate();
		helper_call_custom_function( 'issue_update_validate', [ $this->issue_id, $t_bug, $this->note->note ?? '' ] );
	}

	/** Require a project permission on the issue. */
	private function require_access( string $p_threshold ): void {
		$t_level = $this->project_config_get( $p_threshold );
		if( !access_has_bug_level( $t_level, $this->issue_id ) ) {
			throw new ClientException( 'Access denied', ERROR_ACCESS_DENIED );
		}
	}

	/** Only the dedicated close and reopen forms can transition a read-only issue. */
	private function validate_access(): void {
		if( $this->option( 'webservice' ) && !mci_has_readwrite_access( $this->user_id, $this->project_id ) ) {
			throw new ClientException( 'Access denied', ERROR_ACCESS_DENIED );
		}
		$this->require_access( 'view_bug_threshold' );
		$t_action = $this->option( 'action_type', BUG_UPDATE_TYPE_NORMAL );
		if( $t_action != BUG_UPDATE_TYPE_NORMAL ) {
			$t_allowed = [ 'handler', 'note' ];
			if( $t_action != BUG_UPDATE_TYPE_ASSIGN ) {
				$t_allowed = array_merge( $t_allowed, [
					'status', 'resolution', 'duplicate_id', 'due_date', 'fixed_in_version', 'custom_fields',
				] );
			}
			if( array_diff( array_keys( $this->payload ), $t_allowed ) ) {
				throw new ClientException( 'Unexpected fields for action', ERROR_ACCESS_DENIED );
			}
		}
		switch( $t_action ) {
			case BUG_UPDATE_TYPE_CLOSE:
				if( !access_can_close_bug( $this->old_bug_data ) ) {
					throw new ClientException( 'Cannot close issue', ERROR_ACCESS_DENIED );
				}
				return;
			case BUG_UPDATE_TYPE_REOPEN:
				if( !access_can_reopen_bug( $this->old_bug_data ) ) {
					throw new ClientException( 'Cannot reopen issue', ERROR_ACCESS_DENIED );
				}
				return;
			case BUG_UPDATE_TYPE_ASSIGN:
				$this->require_access( 'update_bug_assign_threshold' );
				break;
			case BUG_UPDATE_TYPE_CHANGE_STATUS:
				# Group status actions use the target status threshold below.
				if( !$this->option( 'group_action' ) ) {
					$this->require_access( 'update_bug_status_threshold' );
				}
				break;
			default:
				# These single-field web actions check their own thresholds in field validation.
				$t_web = $this->option( 'group_action' ) || $this->option( 'form' );
				$t_special = [ 'sticky', 'target_version', 'due_date', 'view_state', 'custom_fields' ];
				$t_field = count( $this->payload ) == 1 ? array_key_first( $this->payload ) : null;
				if( !$t_web || !in_array( $t_field, $t_special, true ) ) {
					$this->require_access( 'update_bug_threshold' );
				}
		}
		if( bug_is_readonly( $this->issue_id ) ) {
			throw new ClientException( 'Issue is read-only', ERROR_BUG_READ_ONLY_ACTION_DENIED, [ $this->issue_id ] );
		}
	}

	/** Parse scalar fields and object references, retaining omitted values. */
	private function validate_fields(): void {
		$t_bug = $this->bug_data;
		$t_fields = [ 'summary', 'description', 'steps_to_reproduce', 'additional_information',
			'os', 'os_build', 'platform', 'build' ];
		foreach( $t_fields as $t_field ) {
			if( $this->payload_key_exists( $t_field ) ) {
				$t_value = $this->payload( $t_field, '' );
				if( !is_scalar( $t_value ) ) {
					throw new ClientException( 'Expected text', ERROR_INVALID_FIELD_VALUE, [ $t_field ] );
				}
				$t_bug->$t_field = (string)$t_value;
			}
		}
		if( $this->payload_key_exists( 'category' ) ) {
			$t_bug->category_id = mci_get_category_id( $this->payload( 'category' ), $this->project_id );
		}
		$t_enums = [ 'priority', 'severity', 'reproducibility', 'projection', 'eta', 'status', 'resolution' ];
		foreach( $t_enums as $t_field ) {
			$t_ref = $this->payload( $t_field );
			if( $t_ref === null ) {
				continue;
			}
			$t_enum = $this->project_config_get( $t_field . '_enum_string' );
			$t_id = $t_ref['id'] ?? null;
			if( !$t_id && is_string( $t_ref['name'] ?? null ) ) {
				$t_id = MantisEnum::getValue( $t_enum, $t_ref['name'] );
			}
			if( !is_numeric( $t_id ) || !MantisEnum::hasValue( $t_enum, $t_id ) ) {
				throw new ClientException( 'Invalid ' . $t_field, ERROR_INVALID_FIELD_VALUE, [ $t_field ] );
			}
			$t_bug->$t_field = (int)$t_id;
		}
		if( $this->payload( 'view_state' ) !== null ) {
			$t_bug->view_state = helper_parse_view_state( $this->payload( 'view_state' ) );
			if( $this->option( 'group_action' ) || $t_bug->view_state != $this->old_bug_data->view_state ) {
				$this->require_access( 'change_view_status_threshold' );
			}
		}
		if( $this->payload( 'sticky' ) !== null ) {
			$t_sticky = $this->payload( 'sticky' );
			if( !in_array( $t_sticky, [ true, false, 0, 1, '0', '1' ], true ) ) {
				throw new ClientException( 'Invalid sticky flag', ERROR_INVALID_FIELD_VALUE, [ 'sticky' ] );
			}
			if( $t_sticky != $t_bug->sticky || !$this->option( 'webservice' ) ) {
				$this->require_access( 'set_bug_sticky_threshold' );
			}
			$t_bug->sticky = (int)$t_sticky;
		}
		if( $this->payload_key_exists( 'due_date' ) ) {
			$t_date = $this->payload( 'due_date', '' );
			if( !is_int( $t_date ) && !is_string( $t_date ) ) {
				throw new ClientException( 'Invalid date', ERROR_INVALID_FIELD_VALUE, [ 'due_date' ] );
			}
			$t_bug->due_date = is_int( $t_date ) ? $t_date : date_strtotime( $t_date );
			if( $this->option( 'group_action' ) || $t_bug->due_date != $this->old_bug_data->due_date ) {
				$this->require_access( 'due_date_update_threshold' );
			}
		}
		if( $this->payload( 'profile_id' ) !== null && $this->payload( 'profile_id' ) != $t_bug->profile_id ) {
			$t_id = $this->payload( 'profile_id' );
			if( $t_id != 0 ) {
				$t_profile = new ProfileData( helper_parse_id( $t_id, 'profile_id' ) );
				if( !$t_profile->is_global() && $t_profile->user_id != $this->user_id ) {
					throw new ClientException( 'Access denied', ERROR_ACCESS_DENIED );
				}
			}
			$t_bug->profile_id = (int)$t_id;
		}
		if( $this->option( 'form' ) && $this->payload( 'duplicate_id' ) ) {
			$t_bug->duplicate_id = helper_parse_issue_id( $this->payload( 'duplicate_id' ), 'duplicate_id' );
			bug_ensure_exists( $t_bug->duplicate_id );
			$t_project_id = bug_get_field( $t_bug->duplicate_id, 'project_id' );
			$t_level = config_get( 'update_bug_threshold', null, NO_USER, $t_project_id );
			if( !access_has_bug_level( $t_level, $t_bug->duplicate_id ) ) {
				throw new ClientException( 'Access denied', ERROR_RELATIONSHIP_ACCESS_LEVEL_TO_DEST_BUG_TOO_LOW );
			}
		}
	}

	/** Check both the assigning user and the new assignee. */
	private function validate_users(): void {
		$t_bug = $this->bug_data;
		foreach( [ 'reporter', 'handler' ] as $t_field ) {
			if( !$this->payload_key_exists( $t_field ) ) {
				continue;
			}
			$t_user = $this->payload( $t_field, [ 'id' => NO_USER ] );
			if( !is_array( $t_user ) || ( isset( $t_user['id'] ) && !is_numeric( $t_user['id'] ) ) ) {
				throw new ClientException( 'Invalid user', ERROR_INVALID_FIELD_VALUE, [ $t_field ] );
			}
			foreach( [ 'name', 'email', 'real_name', 'name_or_realname' ] as $t_key ) {
				if( isset( $t_user[$t_key] ) && !is_string( $t_user[$t_key] ) ) {
					throw new ClientException( 'Invalid user', ERROR_INVALID_FIELD_VALUE, [ $t_field ] );
				}
			}
			$t_property = $t_field . '_id';
			if( isset( $t_user['id'] ) && $t_user['id'] == $t_bug->$t_property && $t_bug->$t_property != NO_USER ) {
				continue;
			}
			$t_bug->$t_property = user_get_id_by_user_info( $t_user, true, $t_field == 'handler' );
		}
		if( $t_bug->reporter_id != $this->old_bug_data->reporter_id ) {
			$t_level = $this->project_config_get( 'report_bug_threshold' );
			if( !access_has_project_level( $t_level, $this->project_id, $t_bug->reporter_id ) ) {
				throw new ClientException( 'Invalid reporter', ERROR_USER_DOES_NOT_HAVE_REQ_ACCESS );
			}
		}
		if( $t_bug->handler_id == $this->old_bug_data->handler_id ) {
			return;
		}
		$this->require_access( 'update_bug_assign_threshold' );
		if( $t_bug->handler_id == NO_USER ) {
			return;
		}
		$t_level = $this->project_config_get( 'handle_bug_threshold' );
		if( !access_has_project_level( $t_level, $this->project_id, $t_bug->handler_id ) ) {
			throw new ClientException( 'Invalid handler', ERROR_HANDLER_ACCESS_TOO_LOW );
		}
		if( $this->project_config_get( 'enable_sponsorship' )
			&& sponsorship_get_amount( sponsorship_get_all_ids( $this->issue_id ) ) > 0
		) {
			$t_level = $this->project_config_get( 'handle_sponsored_bugs_threshold' );
			if( !access_has_project_level( $t_level, $this->project_id, $t_bug->handler_id ) ) {
				throw new ClientException( 'Access denied', ERROR_SPONSORSHIP_HANDLER_ACCESS_LEVEL_TOO_LOW );
			}
			$this->require_access( 'assign_sponsored_bugs_threshold' );
		}
	}

	/** Resolve version names and IDs in the issue's project hierarchy. */
	private function validate_versions(): void {
		foreach( [ 'version', 'fixed_in_version', 'target_version' ] as $t_field ) {
			# A full SOAP update replaces the target only for users who can edit it.
			$t_soap_target = $t_field == 'target_version' && $this->option( 'webservice' ) == 'soap';
			if( !$t_soap_target && !$this->payload_key_exists( $t_field ) ) {
				continue;
			}
			$t_value = $this->payload( $t_field, '' );
			if( $t_value === $this->bug_data->$t_field && !$this->option( 'group_action' ) ) {
				continue;
			}
			if( $t_field == 'target_version' ) {
				$t_threshold = $this->project_config_get( 'roadmap_update_threshold' );
				if( !access_has_bug_level( $t_threshold, $this->issue_id ) ) {
					if( $t_soap_target ) {
						continue;
					}
					throw new ClientException( 'Cannot change target version', ERROR_ACCESS_DENIED );
				}
			}
			if( $this->option( 'form' ) || $this->option( 'group_action' ) ) {
				if( $t_field == 'fixed_in_version' && $this->option( 'form' ) ) {
					$this->require_access( 'update_bug_threshold' );
				}
				$t_id = is_blank( $t_value ) ? 0 : version_get_id( $t_value, $this->project_id );
				if( $t_id === false ) {
					throw new ClientException( 'Version not found', ERROR_VERSION_NOT_FOUND, [ $t_value ] );
				}
			} else {
				$t_id = mci_get_version_id( $t_value, $this->project_id, $t_field );
			}
			$t_version = $t_id ? version_get_field( $t_id, 'version' ) : '';
			if( $t_id && version_get_id( $t_version, $this->project_id ) != $t_id ) {
				throw new ClientException( 'Invalid version', ERROR_INVALID_FIELD_VALUE, [ $t_field ] );
			}
			if( $t_version === $this->bug_data->$t_field ) {
				continue;
			}
			if( $t_field == 'version' && $t_id && !version_is_released( $t_id ) ) {
				$t_level = $this->project_config_get( 'report_issues_for_unreleased_versions_threshold' );
				if( !access_has_project_level( $t_level, $this->project_id ) ) {
					throw new ClientException( 'Unreleased version', ERROR_INVALID_FIELD_VALUE, [ 'version' ] );
				}
			}
			$this->bug_data->$t_field = $t_version;
		}
	}

	/** Check the transition and its resolution before applying any side effects. */
	private function validate_workflow(): void {
		$t_old = $this->old_bug_data->status;
		$t_new = $this->bug_data->status;
		$t_resolved = $this->project_config_get( 'bug_resolved_status_threshold' );
		$t_closed = $this->project_config_get( 'bug_closed_status_threshold' );
		$t_reopen = $this->project_config_get( 'bug_reopen_status' );
		$this->closing = $t_old < $t_closed && $t_new >= $t_closed;
		$this->resolving = $t_old < $t_resolved && $t_new >= $t_resolved && !$this->closing;
		$this->reopening = $t_old >= $t_resolved && $t_new <= $t_reopen;
		$t_action = $this->option( 'action_type' );
		if( ( $t_action == BUG_UPDATE_TYPE_CLOSE && $t_new != $t_closed )
			|| ( $t_action == BUG_UPDATE_TYPE_REOPEN && $t_new != $t_reopen )
		) {
			throw new ClientException( 'Invalid status for action', ERROR_INVALID_FIELD_VALUE, [ 'status' ] );
		}
		if( $t_new != $t_old || $t_action == BUG_UPDATE_TYPE_CHANGE_STATUS ) {
			if( $t_action != BUG_UPDATE_TYPE_CLOSE && $t_action != BUG_UPDATE_TYPE_REOPEN ) {
				if( $this->option( 'webservice' ) ) {
					$this->require_access( 'update_bug_status_threshold' );
				}
				$t_level = access_get_status_threshold( $t_new, $this->project_id );
				if( !access_has_bug_level( $t_level, $this->issue_id ) ) {
					throw new ClientException( 'Cannot change status', ERROR_ACCESS_DENIED );
				}
			}
			if( !bug_check_workflow( $t_old, $t_new ) ) {
				$t_from = get_enum_element( 'status', $t_old );
				$t_to = get_enum_element( 'status', $t_new );
				throw new ClientException(
					"Status transition from '$t_from' ($t_old) to '$t_to' ($t_new) is not allowed.",
					ERROR_INVALID_FIELD_VALUE, [ 'status' ] );
			}
			if( ( $this->closing || $this->resolving ) && !$this->project_config_get( 'allow_parent_of_unresolved_to_close' )
				&& !relationship_can_resolve_bug( $this->issue_id )
			) {
				throw new ClientException( 'Unresolved child issues.', ERROR_BUG_RESOLVE_DEPENDANTS_BLOCKING );
			}
		}

		$t_reopened = $this->project_config_get( 'bug_reopen_resolution' );
		if( $this->reopening ) {
			$this->bug_data->resolution = $t_reopened;
		}
		$t_resolution = $this->bug_data->resolution;
		if( $t_resolution == $this->old_bug_data->resolution ) {
			return;
		}
		$t_fixed = $this->project_config_get( 'bug_resolution_fixed_threshold' );
		if( $t_resolution == $t_reopened ) {
			$t_valid = $t_old >= $t_resolved && $t_new < $t_resolved;
		} else {
			$t_valid = ( $t_resolution >= $t_fixed ) == ( $t_new >= $t_resolved );
		}
		if( !$t_valid ) {
			throw new ClientException( 'Invalid resolution', ERROR_INVALID_RESOLUTION,
				[ get_enum_element( 'resolution', $t_resolution ), get_enum_element( 'status', $t_new ) ] );
		}
	}

	/** A transition note is authorized against the original status, even when reopening. */
	private function validate_note(): void {
		$t_note = $this->payload( 'note' );
		if( $t_note === null ) {
			return;
		}
		if( !is_array( $t_note ) || !is_string( $t_note['text'] ?? '' ) ) {
			throw new ClientException( 'Invalid note', ERROR_INVALID_FIELD_VALUE, [ 'note' ] );
		}
		if( !$this->option( 'form' ) && !$this->option( 'group_action' ) ) {
			# API notes go through the same moderation and access checks as notes[].
			unset( $t_note['id'] );
			$this->validate_notes( [ $t_note ] );
			return;
		}
		$t_text = $t_note['text'] ?? '';
		$t_time = $t_note['time_tracking']['duration'] ?? '0:00';
		if( !is_scalar( $t_time ) ) {
			throw new ClientException( 'Invalid duration', ERROR_INVALID_FIELD_VALUE, [ 'time_tracking' ] );
		}
		if( helper_duration_to_minutes( $t_time ) > 0 ) {
			if( !$this->project_config_get( 'time_tracking_enabled' ) ) {
				throw new ClientException( 'Time tracking disabled', ERROR_ACCESS_DENIED );
			}
			$this->require_access( 'time_tracking_edit_threshold' );
			if( is_blank( $t_text ) && !$this->project_config_get( 'time_tracking_without_note' ) ) {
				throw new ClientException( 'Note required', ERROR_EMPTY_FIELD, [ lang_get( 'bugnote' ) ] );
			}
		} else if( is_blank( $t_text ) ) {
			return;
		}
		$this->require_access( 'add_bugnote_threshold' );
		helper_ensure_longtext_length_valid( $t_text, 'bugnote' );
		$t_default = $this->project_config_get( 'default_bugnote_view_status' );
		$t_state = helper_parse_view_state( $t_note['view_state'] ?? [ 'id' => $t_default ] );
		if( $t_state != $t_default ) {
			$this->require_access( 'set_view_status_threshold' );
		}
		$this->note = new BugnoteData();
		$this->note->note = $t_text;
		$this->note->time_tracking = $t_time;
		$this->note->view_state = $t_state;

		$t_bug = $this->bug_data;
		if( $t_text && $this->project_config_get( 'reassign_on_feedback' )
			&& $t_bug->status == $this->project_config_get( 'bug_feedback_status' )
			&& $t_bug->status == $this->old_bug_data->status
			&& $t_bug->handler_id != $this->user_id && $t_bug->reporter_id == $this->user_id
		) {
			$t_setting = $t_bug->handler_id == NO_USER ? 'bug_submit_status' : 'bug_assigned_status';
			$t_bug->status = $this->project_config_get( $t_setting );
		}
	}

	/** Save the issue and related changes before notifying listeners. */
	protected function process(): array {
		$t_issue_id = $this->issue_id;
		$t_old = $this->old_bug_data;
		$t_bug = event_signal( 'EVENT_UPDATE_BUG_DATA', $this->bug_data, $t_old );
		$t_extended = $t_old->description !== $t_bug->description
			|| $t_old->additional_information !== $t_bug->additional_information
			|| $t_old->steps_to_reproduce !== $t_bug->steps_to_reproduce;
		$t_bug->update( $t_extended, true );
		$this->process_related();
		if( $this->note ) {
			$t_note_id = bugnote_add( $t_issue_id, $this->note->note, $this->note->time_tracking,
				$this->note->view_state == VS_PRIVATE, BUGNOTE, '', null, false );
			bugnote_process_mentions( $t_issue_id, $t_note_id, $this->note->note );
			bugnote_clear_bug_cache( $t_issue_id );
		}
		if( $t_bug->duplicate_id && $t_old->duplicate_id != $t_bug->duplicate_id ) {
			relationship_upsert( $t_issue_id, $t_bug->duplicate_id, BUG_DUPLICATE, false );
			foreach( [ $t_old->reporter_id, $t_old->handler_id ] as $t_user_id ) {
				if( user_exists( $t_user_id ) ) {
					bug_monitor( $t_bug->duplicate_id, $t_user_id );
				}
			}
			bug_monitor_copy( $t_issue_id, $t_bug->duplicate_id );
		}
		event_signal( 'EVENT_UPDATE_BUG', [ $t_old, $t_bug ] );
		helper_call_custom_function( 'issue_update_notify', [ $t_issue_id ] );
		if( !$this->option( 'mute' ) ) {
			$this->notify( $t_bug );
		}
		return [ 'issue_id' => $t_issue_id ];
	}

	/** Send one notification for the most significant change. */
	private function notify( BugData $p_bug ): void {
		if( $this->resolving ) {
			email_resolved( $this->issue_id );
			email_relationship_child_resolved( $this->issue_id );
		} else if( $this->closing ) {
			email_close( $this->issue_id );
			email_relationship_child_closed( $this->issue_id );
		} else if( $this->reopening ) {
			email_bug_reopened( $this->issue_id );
		} else if( $this->old_bug_data->handler_id != $p_bug->handler_id ) {
			email_owner_changed( $this->issue_id, $this->old_bug_data->handler_id, $p_bug->handler_id );
		} else if( $this->old_bug_data->status != $p_bug->status ) {
			$t_new_status_label = MantisEnum::getLabel( $this->project_config_get( 'status_enum_string' ), $p_bug->status );
			$t_new_status_label = str_replace( ' ', '_', $t_new_status_label );
			email_bug_status_changed( $this->issue_id, $t_new_status_label );
		} else {
			email_bug_updated( $this->issue_id );
		}
	}

	/**
	 * Validate related resources before writing any part of the issue.
	 * Omitted collections are unchanged; empty tag and monitor lists clear them.
	 */
	private function validate_related(): void {
		foreach( [ 'custom_fields', 'monitors', 'notes', 'tags' ] as $t_key ) {
			$t_items = $this->payload( $t_key );
			if( null === $t_items ) {
				continue;
			}
			if( !is_array( $t_items ) ) {
				throw new ClientException( 'Array expected', ERROR_INVALID_FIELD_VALUE, [ $t_key ] );
			}
			foreach( $t_items as $t_item ) {
				if( !is_array( $t_item ) ) {
					throw new ClientException( 'Object expected', ERROR_INVALID_FIELD_VALUE, [ $t_key ] );
				}
				if( isset( $t_item['id'] ) && !is_scalar( $t_item['id'] ) ) {
					throw new ClientException( 'Invalid id', ERROR_INVALID_FIELD_VALUE, [ $t_key ] );
				}
			}

			switch( $t_key ) {
				case 'custom_fields':
					$this->validate_custom_fields( $t_items );
					break;
				case 'monitors':
					$this->validate_monitors( $t_items );
					break;
				case 'notes':
					$this->validate_notes( $t_items );
					break;
				case 'tags':
					$this->validate_tags( $t_items );
					break;
			}
		}
	}

	/**
	 * Validate submitted fields only. Forms supply native GPC values, including
	 * timestamps and pipe-separated selections, under the same keys as the API.
	 */
	private function validate_custom_fields( array $p_fields ): void {
		$t_form = $this->option( 'form' ) || $this->option( 'group_action' );
		$t_required = 'require_update';
		if( $this->closing ) {
			$t_required = 'require_closed';
		} else if( $this->resolving ) {
			$t_required = 'require_resolved';
		}

		foreach( $p_fields as $t_item ) {
			$t_field = (array)( $t_item['field'] ?? [] );
			if( isset( $t_field['id'] ) && !is_scalar( $t_field['id'] ) ) {
				throw new ClientException( 'Invalid field id', ERROR_INVALID_FIELD_VALUE, [ 'custom_fields' ] );
			}
			if( !isset( $t_item['value'] ) || ( empty( $t_field['id'] ) && !isset( $t_field['name'] ) ) ) {
				throw new ClientException( 'Invalid custom field specification', ERROR_EMPTY_FIELD, [ 'custom_fields' ] );
			}
			if( !empty( $t_field['id'] ) ) {
				$t_id = helper_parse_id( $t_field['id'], 'custom_fields' );
			} else {
				$t_id = is_string( $t_field['name'] ) ? custom_field_get_id_from_name( $t_field['name'] ) : false;
			}
			if( !$t_id || !custom_field_is_linked( $t_id, $this->project_id ) ) {
				throw new ClientException( 'Custom field not found', ERROR_CUSTOM_FIELD_NOT_FOUND, [ 'custom_fields' ] );
			}
			if( !custom_field_has_write_access( $t_id, $this->issue_id ) ) {
				# API clients may submit a complete issue, including read-only fields.
				if( !$t_form ) {
					continue;
				}
				throw new ClientException( 'Cannot write custom field', ERROR_ACCESS_DENIED );
			}

			$t_def = custom_field_get_definition( $t_id );
			$t_value = $t_item['value'];
			if( $t_form && $t_def[$t_required] && is_scalar( $t_value ) && is_blank( $t_value ) ) {
				throw new ClientException( 'Custom field is required', ERROR_EMPTY_FIELD,
					[ lang_get_defaulted( $t_def['name'] ) ] );
			}
			if( !is_scalar( $t_value ) || !custom_field_validate( $t_id, $t_value ) ) {
				if( $t_form ) {
					throw new ClientException( 'Invalid custom field value', ERROR_CUSTOM_FIELD_INVALID_VALUE,
						[ lang_get_defaulted( $t_def['name'] ) ] );
				}
				throw new ClientException( 'Invalid custom field value', ERROR_INVALID_FIELD_VALUE, [ 'value' ] );
			}
			$this->custom_fields[$t_id] = $t_value;
		}
	}

	/**
	 * Validate monitor additions and preserve monitors the caller cannot remove.
	 */
	private function validate_monitors( array $p_monitors ): void {
		$t_existing = bug_get_monitors( $this->issue_id );
		$t_users = [];
		foreach( $p_monitors as $t_monitor ) {
			$t_id = helper_parse_id( $t_monitor['id'] ?? null, 'monitors' );
			$t_users[$t_id] = [ 'id' => $t_id ];
		}
		$t_add = array_diff_key( $t_users, array_flip( $t_existing ) );
		if( $t_add ) {
			$this->monitor_add = new MonitorAddCommand( [
				'query' => [ 'issue_id' => $this->issue_id ],
				'payload' => [ 'users' => array_values( $t_add ) ],
			] );
			$this->monitor_add->wrapped_validate();
		}
		foreach( array_diff( $t_existing, array_keys( $t_users ) ) as $t_id ) {
			$t_setting = $t_id == $this->user_id ? 'monitor_bug_threshold' : 'monitor_delete_others_bug_threshold';
			$t_threshold = $this->project_config_get( $t_setting );
			if( access_has_bug_level( $t_threshold, $this->issue_id ) ) {
				$this->monitor_removals[] = $t_id;
			}
		}
	}

	/**
	 * Resolve tag references and validate only the changes to the attached set.
	 */
	private function validate_tags( array $p_tags ): void {
		$t_attached = array_column( tag_bug_get_attached( $this->issue_id ), null, 'id' );
		$t_desired = [];
		$t_new = [];
		foreach( $p_tags as $t_tag ) {
			if( isset( $t_tag['id'] ) ) {
				$t_id = helper_parse_id( $t_tag['id'], 'tags' );
				tag_ensure_exists( $t_id );
			} else if( is_string( $t_tag['name'] ?? null ) ) {
				$t_name = trim( $t_tag['name'] );
				$t_row = tag_get_by_name( $t_name );
				if( false === $t_row ) {
					if( !tag_can_create( $this->user_id ) ) {
						throw new ClientException( 'Cannot create tag', ERROR_ACCESS_DENIED );
					}
					tag_ensure_name_is_valid( $t_name );
					if( mb_strlen( $t_name ) > 100 ) {
						throw new ClientException( 'Tag name too long', ERROR_FIELD_TOO_LONG, [ 'tags', 100 ] );
					}
					$t_new[mb_strtolower( $t_name )] = [ 'name' => $t_name ];
					continue;
				}
				$t_id = $t_row['id'];
			} else {
				throw new ClientException( 'Tag id or name expected', ERROR_INVALID_FIELD_VALUE, [ 'tags' ] );
			}
			$t_desired[$t_id] = [ 'id' => $t_id ];
		}

		foreach( array_diff_key( $t_attached, $t_desired ) as $t_id => $t_tag ) {
			# tag_bug_detach() also checks the own-tag policy for creators and attachers.
			if( $this->user_id == $t_tag['user_id'] || $this->user_id == $t_tag['user_attached'] ) {
				$t_threshold = $this->project_config_get( 'tag_detach_own_threshold' );
				if( !access_has_bug_level( $t_threshold, $this->issue_id ) ) {
					throw new ClientException( 'Cannot detach tag', ERROR_ACCESS_DENIED );
				}
			}
			$t_command = new TagDetachCommand( [
				'query' => [ 'issue_id' => $this->issue_id, 'tag_id' => $t_id ],
			] );
			$t_command->wrapped_validate();
			$this->tag_commands[] = $t_command;
		}
		$t_add = array_merge( array_diff_key( $t_desired, $t_attached ), $t_new );
		if( $t_add ) {
			$t_command = new TagAttachCommand( [
				'query' => [ 'issue_id' => $this->issue_id ],
				'payload' => [ 'tags' => array_values( $t_add ) ],
			] );
			$t_command->wrapped_validate();
			$this->tag_commands[] = $t_command;
		}
	}

	/**
	 * Queue new notes and edits in request order. Never pass client files,
	 * reporter overrides or note attributes to the add command.
	 */
	private function validate_notes( array $p_notes ): void {
		$t_visible = null;
		foreach( $p_notes as $t_note ) {
			$t_id = 0;
			if( !empty( $t_note['id'] ) ) {
				$t_id = helper_parse_id( $t_note['id'], 'notes' );
				if( null === $t_visible ) {
					$t_rows = bugnote_get_all_visible_bugnotes( $this->issue_id, 'DESC', 0 );
					$t_visible = array_column( $t_rows, null, 'id' );
				}
				# Ignore unknown or invisible notes, as for a full SOAP update.
				if( !isset( $t_visible[$t_id] ) ) {
					continue;
				}
			}

			$t_text = $t_note['text'] ?? '';
			if( !is_string( $t_text ) ) {
				throw new ClientException( 'Invalid note text', ERROR_INVALID_FIELD_VALUE, [ 'text' ] );
			}
			helper_ensure_longtext_length_valid( $t_text, 'bugnote' );
			$t_state = isset( $t_note['view_state'] ) ? (array)$t_note['view_state'] : null;
			if( ( isset( $t_state['name'] ) && !is_string( $t_state['name'] ) )
				|| ( isset( $t_state['id'] ) && !is_numeric( $t_state['id'] ) ) ) {
				throw new ClientException( 'Invalid view state', ERROR_INVALID_FIELD_VALUE, [ 'view_state' ] );
			}
			$t_duration = $t_note['time_tracking'] ?? null;
			if( null !== $t_duration && !is_numeric( $t_duration ) && !is_string( $t_duration ) ) {
				$t_tracking = (array)$t_duration;
				$t_duration = $t_tracking['duration'] ?? null;
				if( !is_string( $t_duration ) && !is_numeric( $t_duration ) ) {
					throw new ClientException( 'Invalid duration', ERROR_INVALID_FIELD_VALUE, [ 'time_tracking' ] );
				}
			}

			if( !$t_id ) {
				if( is_blank( $t_text ) && !$this->project_config_get( 'time_tracking_without_note' ) ) {
					throw new ClientException( 'Note required', ERROR_EMPTY_FIELD, [ lang_get( 'bugnote' ) ] );
				}
				$t_command = new IssueNoteAddCommand( [
					'query' => [ 'issue_id' => $this->issue_id ],
					'payload' => [
						'text' => $t_text,
						'reporter' => [ 'id' => $this->user_id ],
						'view_state' => $t_state,
						'time_tracking' => [ 'duration' => $t_duration ],
					],
					'options' => [
						'mute' => true,
						'skip_moderation' => $this->option( 'skip_moderation', false ),
						# A reply must not override the status selected in this update.
						'skip_reassign' => $this->bug_data->status != $this->old_bug_data->status,
					],
				] );
				$t_command->wrapped_validate();
				$this->note_changes[] = $t_command;
				continue;
			}

			$t_old = $t_visible[$t_id];
			$t_changes = [];
			if( isset( $t_note['text'] ) && $t_text !== $t_old->note ) {
				$t_changes['text'] = $t_text;
			}
			if( null !== $t_state ) {
				$t_view_state = helper_parse_view_state( $t_state );
				if( $t_view_state != $t_old->view_state ) {
					$t_setting = $this->user_id == $t_old->reporter_id
						? 'bugnote_user_change_view_state_threshold' : 'change_view_status_threshold';
					$t_threshold = $this->project_config_get( $t_setting );
					if( !access_has_bugnote_level( $t_threshold, $t_id ) ) {
						throw new ClientException( 'Cannot change note visibility', ERROR_ACCESS_DENIED );
					}
					$t_changes['private'] = VS_PRIVATE == $t_view_state;
				}
			}
			if( null !== $t_duration && helper_duration_to_minutes( $t_duration ) != $t_old->time_tracking ) {
				$t_view_threshold = $this->project_config_get( 'time_tracking_view_threshold' );
				$t_threshold = $this->project_config_get( 'time_tracking_edit_threshold' );
				if( !$this->project_config_get( 'time_tracking_enabled' )
					|| !access_has_bug_level( $t_view_threshold, $this->issue_id )
					|| !access_has_bug_level( $t_threshold, $this->issue_id ) ) {
					throw new ClientException( 'Cannot edit time tracking', ERROR_ACCESS_DENIED );
				}
				$t_changes['duration'] = $t_duration;
			}
			if( !$t_changes ) {
				continue;
			}
			$t_own = $this->project_config_get( 'bugnote_user_edit_threshold' );
			$t_any = $this->project_config_get( 'update_bugnote_threshold' );
			$t_can_edit_own = $t_old->reporter_id == $this->user_id && access_has_bugnote_level( $t_own, $t_id );
			if( !$t_can_edit_own && !access_has_bugnote_level( $t_any, $t_id ) ) {
				throw new ClientException( 'Cannot edit note', ERROR_ACCESS_DENIED );
			}
			$t_changes['id'] = $t_id;
			$this->note_changes[] = $t_changes;
		}
	}

	/**
	 * Apply validated changes before the issue update sends notifications.
	 */
	private function process_related(): void {
		foreach( $this->custom_fields as $t_id => $t_value ) {
			if( !custom_field_set_value( $t_id, $this->issue_id, $t_value ) ) {
				throw new ClientException( 'Invalid custom field value', ERROR_INVALID_FIELD_VALUE, [ 'value' ] );
			}
		}
		$this->monitor_add?->wrapped_process();
		foreach( $this->monitor_removals as $t_id ) {
			bug_unmonitor( $this->issue_id, $t_id );
		}
		foreach( $this->note_changes as $t_change ) {
			if( $t_change instanceof IssueNoteAddCommand ) {
				$t_change->wrapped_process();
				continue;
			}
			$t_id = $t_change['id'];
			if( isset( $t_change['text'] ) ) {
				bugnote_set_text( $t_id, $t_change['text'] );
			}
			if( isset( $t_change['private'] ) ) {
				bugnote_set_view_state( $t_id, $t_change['private'] );
			}
			if( isset( $t_change['duration'] ) ) {
				bugnote_set_time_tracking( $t_id, $t_change['duration'] );
			}
			bugnote_date_update( $t_id );
		}
		if( $this->note_changes ) {
			bugnote_clear_bug_cache( $this->issue_id );
		}
		foreach( $this->tag_commands as $t_command ) {
			$t_command->wrapped_process();
		}
		if( $this->tag_commands ) {
			tag_clear_cache_bug_tags( $this->issue_id );
		}
	}
}
