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
 * This page allows actions to be performed an an array of bugs
 *
 * @package MantisBT
 * @copyright Copyright 2000 - 2002  Kenzaburo Ito - kenito@300baud.org
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 *
 * @uses core.php
 * @uses access_api.php
 * @uses authentication_api.php
 * @uses bug_api.php
 * @uses config_api.php
 * @uses constant_inc.php
 * @uses custom_field_api.php
 * @uses date_api.php
 * @uses error_api.php
 * @uses event_api.php
 * @uses form_api.php
 * @uses gpc_api.php
 * @uses helper_api.php
 * @uses html_api.php
 * @uses lang_api.php
 * @uses print_api.php
 * @uses string_api.php
 * @uses utility_api.php
 *
 * Unhandled exceptions will be caught by the default error handler
 * @noinspection PhpUnhandledExceptionInspection
 */

require_once( 'core.php' );
require_api( 'access_api.php' );
require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'custom_field_api.php' );
require_api( 'date_api.php' );
require_api( 'error_api.php' );
require_api( 'event_api.php' );
require_api( 'form_api.php' );
require_api( 'gpc_api.php' );
require_api( 'helper_api.php' );
require_api( 'html_api.php' );
require_api( 'lang_api.php' );
require_api( 'print_api.php' );
require_api( 'string_api.php' );
require_api( 'utility_api.php' );

use Mantis\Exceptions\ClientException;

auth_ensure_user_authenticated();
helper_begin_long_process();

$f_action	= gpc_get_string( 'action' );
$f_custom_field_id = gpc_get_int( 'custom_field_id', 0 );
$f_bug_arr	= gpc_get_int_array( 'bug_arr', array() );
$f_bug_notetext = gpc_get_string( 'bugnote_text', '' );
$f_bug_noteprivate = gpc_get_bool( 'private' );
$t_form_name = 'bug_actiongroup_' . $f_action;
form_security_validate( $t_form_name );

$t_custom_group_actions = config_get( 'custom_group_actions' );

foreach( $t_custom_group_actions as $t_custom_group_action ) {
	if( $f_action == $t_custom_group_action['action'] ) {
		require_once( $t_custom_group_action['action_page'] );
		exit;
	}
}

$t_failed_ids = array();

if( 0 != $f_custom_field_id ) {
	$t_custom_field_def = custom_field_get_definition( $f_custom_field_id );
}

$t_prev_project_id = project_override_get();

foreach( $f_bug_arr as $t_bug_id ) {
	bug_ensure_exists( $t_bug_id );
	$t_bug = bug_get( $t_bug_id, true );

	# Override the current project to avoid problems with categories and handlers lists etc.
	project_override( $t_bug->project_id );

	# Make sure user has access to the bug
	access_ensure_bug_level( config_get( 'view_bug_threshold' ), $t_bug_id );

	$t_action_type = BUG_UPDATE_TYPE_NORMAL;
	$t_payload = [];
	$t_mute = false;

	switch( $f_action ) {
		case 'CLOSE':
			$t_action_type = BUG_UPDATE_TYPE_CLOSE;
			$t_payload['status'] = [ 'id' => config_get( 'bug_closed_status_threshold', null, NO_USER ) ];
			break;
		case 'DELETE':
			if( access_has_bug_level( config_get( 'delete_bug_threshold' ), $t_bug_id ) ) {
				$t_data = array( 'query' => array( 'id' => $t_bug_id ) );
				$t_command = new IssueDeleteCommand( $t_data );
				$t_command->execute();
			} else {
				$t_failed_ids[$t_bug_id] = lang_get( 'bug_actiongroup_access' );
			}
			break;
		case 'MOVE':
			$f_project_id = gpc_get_int( 'project_id' );
			try {
				$t_data = array(
					'query' => array( 'issue_id' => $t_bug_id ),
					'payload' => array( 'project' => array( 'id' => $f_project_id ) ),
				);
				if( !is_blank( $f_bug_notetext ) ) {
					$t_data['payload']['note'] = array(
						'text' => $f_bug_notetext,
						'view_state' => array( 'id' => $f_bug_noteprivate ? VS_PRIVATE : VS_PUBLIC ),
					);
				}
				( new IssueMoveCommand( $t_data ) )->execute();
			} catch( ClientException $e ) {
				$t_failed_ids[$t_bug_id] = lang_get( 'bug_actiongroup_access' );
			}
			break;
		case 'COPY':
			$f_project_id = gpc_get_int( 'project_id' );

			if( access_has_project_level( config_get( 'report_bug_threshold' ), $f_project_id ) ) {
				# Copy everything except history
				bug_copy( $t_bug_id, $f_project_id, true, true, false, true, true, true );
			} else {
				$t_failed_ids[$t_bug_id] = lang_get( 'bug_actiongroup_access' );
			}
			break;
		case 'ASSIGN':
			$t_action_type = BUG_UPDATE_TYPE_ASSIGN;
			$t_payload['handler'] = [ 'id' => gpc_get_int( 'assign' ) ];
			break;
		case 'RESOLVE':
			$t_resolved = config_get( 'bug_resolved_status_threshold', null, NO_USER );
			if( $t_bug->status >= $t_resolved ) {
				$t_failed_ids[$t_bug_id] = lang_get( 'bug_actiongroup_status' );
				break;
			}
			$t_action_type = BUG_UPDATE_TYPE_CHANGE_STATUS;
			$t_payload['status'] = [ 'id' => $t_resolved ];
			$t_payload['resolution'] = [ 'id' => gpc_get_int( 'resolution' ) ];
			$t_payload['fixed_in_version'] = gpc_get_string( 'fixed_in_version', '' );
			if( $t_bug->handler_id == NO_USER ) {
				$t_payload['handler'] = [ 'id' => auth_get_current_user_id() ];
			}
			break;
		case 'UP_PRIOR':
			$t_payload['priority'] = [ 'id' => gpc_get_int( 'priority' ) ];
			break;
		case 'UP_STATUS':
			$t_action_type = BUG_UPDATE_TYPE_CHANGE_STATUS;
			$t_payload['status'] = [ 'id' => gpc_get_int( 'status' ) ];
			break;
		case 'UP_CATEGORY':
			$t_payload['category'] = [ 'id' => gpc_get_int( 'category' ) ];
			break;
		case 'UP_PRODUCT_VERSION':
			$t_payload['version'] = gpc_get_string( 'product_version' );
			break;
		case 'UP_FIXED_IN_VERSION':
			$t_payload['fixed_in_version'] = gpc_get_string( 'fixed_in_version' );
			break;
		case 'UP_TARGET_VERSION':
			$t_payload['target_version'] = gpc_get_string( 'target_version' );
			break;
		case 'UP_DUE_DATE':
			$f_due_date = gpc_get_string( 'due_date', null );
			if( $f_due_date !== null ) {
				$t_payload['due_date'] = $f_due_date;
				$t_mute = true;
			}
			break;
		case 'VIEW_STATUS':
			$t_payload['view_state'] = [ 'id' => gpc_get_int( 'view_status' ) ];
			break;
		case 'SET_STICKY':
			$t_payload['sticky'] = !$t_bug->sticky;
			$t_mute = true;
			break;
		case 'CUSTOM':
			if( 0 === $f_custom_field_id ) {
				throw new ClientException( "Invalid custom field Id", ERROR_CUSTOM_FIELD_NOT_FOUND );
			}
			$t_form_var = 'custom_field_' . $f_custom_field_id;
			$t_payload['custom_fields'][] = [
				'field' => [ 'id' => $f_custom_field_id ],
				'value' => gpc_get_custom_field( $t_form_var, $t_custom_field_def['type'], null ),
			];
			break;
		default:
			throw new ClientException( "Unknown Group action", ERROR_GENERIC );
	}

	if( $t_payload ) {
		if( $t_action_type != BUG_UPDATE_TYPE_NORMAL && !is_blank( $f_bug_notetext ) ) {
			$t_payload['note'] = [
				'text' => $f_bug_notetext,
				'view_state' => [ 'id' => $f_bug_noteprivate ? VS_PRIVATE : VS_PUBLIC ],
			];
		}
		try {
			$t_command = new IssueUpdateCommand( [
				'query' => [ 'issue_id' => $t_bug_id ],
				'payload' => $t_payload,
				'options' => [ 'group_action' => true, 'action_type' => $t_action_type, 'mute' => $t_mute ],
			] );
			$t_command->execute();
		} catch( ClientException $e ) {
			$t_failed_ids[$t_bug_id] = match( $e->getCode() ) {
				ERROR_ACCESS_DENIED, ERROR_USER_DOES_NOT_HAVE_REQ_ACCESS => lang_get( 'bug_actiongroup_access' ),
				ERROR_BUG_READ_ONLY_ACTION_DENIED => lang_get( 'actiongroup_error_issue_is_readonly' ),
				ERROR_HANDLER_ACCESS_TOO_LOW => lang_get( 'bug_actiongroup_handler' ),
				ERROR_CATEGORY_NOT_FOUND, ERROR_CATEGORY_NOT_FOUND_FOR_PROJECT => lang_get( 'bug_actiongroup_category' ),
				ERROR_VERSION_NOT_FOUND => lang_get( 'bug_actiongroup_version' ),
				default => error_string( $e->getCode(), $e->getParams() ),
			};
		}
	}

	# Bug Action Event
	event_signal( 'EVENT_BUG_ACTION', array( $f_action, $t_bug_id ) );
}

project_override( $t_prev_project_id );

form_security_purge( $t_form_name );

if( count( $t_failed_ids ) > 0 ) {
	require_css( 'status_config.php' );
	bug_group_action_print_top();
	bug_group_action_print_results( $t_failed_ids );
	bug_group_action_print_bottom();
} else {
	print_header_redirect( 'view_all_bug_page.php' );
}
