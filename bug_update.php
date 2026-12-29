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
 * Update bug data then redirect to the appropriate viewing page
 *
 * @package MantisBT
 * @copyright Copyright 2000 - 2002  Kenzaburo Ito - kenito@300baud.org
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 */

require_once( 'core.php' );
require_api( 'bug_api.php' );
require_api( 'custom_field_api.php' );
require_api( 'form_api.php' );
require_api( 'gpc_api.php' );
require_api( 'print_api.php' );

form_security_validate( 'bug_update' );

$f_bug_id = gpc_get_int( 'bug_id' );
$f_action = gpc_get_string( 'action_type', BUG_UPDATE_TYPE_NORMAL );
$t_project_id = bug_get_field( $f_bug_id, 'project_id' );
project_override( $t_project_id );

# The quick actions have different permissions. Only accept fields from their forms.
$t_payload = [];
if( gpc_isset( 'handler_id' ) ) {
	$t_payload['handler'] = [ 'id' => gpc_get_int( 'handler_id' ) ];
}
if( $f_action == BUG_UPDATE_TYPE_NORMAL ) {
	$t_fields = [ 'summary', 'description', 'additional_information', 'steps_to_reproduce',
		'build', 'platform', 'os', 'os_build', 'version', 'target_version' ];
	foreach( $t_fields as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_payload[$t_field] = gpc_get_string( $t_field );
		}
	}
	foreach( [ 'category', 'reporter' ] as $t_field ) {
		if( gpc_isset( $t_field . '_id' ) ) {
			$t_payload[$t_field] = [ 'id' => gpc_get_int( $t_field . '_id' ) ];
		}
	}
	foreach( [ 'eta', 'priority', 'projection', 'reproducibility', 'severity', 'view_state' ] as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_payload[$t_field] = [ 'id' => gpc_get_int( $t_field ) ];
		}
	}
}
if( $f_action != BUG_UPDATE_TYPE_ASSIGN ) {
	foreach( [ 'status', 'resolution' ] as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_payload[$t_field] = [ 'id' => gpc_get_int( $t_field ) ];
		}
	}
	foreach( [ 'due_date', 'fixed_in_version' ] as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_payload[$t_field] = gpc_get_string( $t_field );
		}
	}
	$t_payload['duplicate_id'] = gpc_get_int( 'duplicate_id', 0 );
	$t_payload['note'] = [
		'text' => gpc_get_string( 'bugnote_text', '' ),
		'view_state' => [ 'id' => gpc_get_bool( 'private' ) ? VS_PRIVATE : VS_PUBLIC ],
		'time_tracking' => [ 'duration' => gpc_get_string( 'time_tracking', '0:00' ) ],
	];
	foreach( custom_field_get_linked_ids( $t_project_id ) as $t_id ) {
		if( custom_field_is_present( $t_id ) ) {
			$t_type = custom_field_get_field( $t_id, 'type' );
			$t_payload['custom_fields'][] = [
				'field' => [ 'id' => $t_id ],
				'value' => gpc_get_custom_field( 'custom_field_' . $t_id, $t_type, '' ),
			];
		}
	}
}

$t_command = new IssueUpdateCommand( [
	'query' => [ 'issue_id' => $f_bug_id ],
	'payload' => $t_payload,
	'options' => [ 'form' => true, 'action_type' => $f_action, 'last_updated' => gpc_get_string( 'last_updated' ) ],
] );
$t_command->execute();

form_security_purge( 'bug_update' );

print_header_redirect_view( $f_bug_id );
