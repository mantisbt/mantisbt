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

require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'file_api.php' );
require_api( 'helper_api.php' );

use Mantis\Exceptions\ClientException;

/**
 * A command that deletes an issue attachment.
 *
 * Payload:
 * - query:
 *   - issue_id: issue identifier (optional); if not given, will be retrieved
 *               from the file record.
 *   - file_id: attachment identifier (must belong to issue_id if provided)
 */
class IssueFileDeleteCommand extends Command {
	/** @var int */
	private $issue_id;

	/** @var int */
	private $file_id;

	/**
	 * Validate the deletion request and its permissions.
	 *
	 * @throws ClientException
	 */
	protected function validate() {
		$this->file_id = helper_parse_id( $this->query( 'file_id' ), 'file_id' );
		$t_file_issue_id = file_get_field( $this->file_id, 'bug_id' );

		$t_issue_id = (string)$this->query( 'issue_id' );
		if( is_blank( $t_issue_id ) ) {
			# Issue id was not specified, retrieve it from the file
			if( $t_file_issue_id === false ) {
				throw new ClientException( "Attachment '$this->file_id' not found",
					ERROR_FILE_NOT_FOUND,
					[ $this->file_id ]
				);
			}
			$this->issue_id = (int)$t_file_issue_id;
		} else {
			$this->issue_id = helper_parse_issue_id( $t_issue_id );
		}
		bug_ensure_exists( $this->issue_id );

		# A missing attachment and an attachment belonging to another issue are
		# handled identically to avoid exposing whether a file id exists.
		if( (int)$t_file_issue_id !== $this->issue_id ) {
			throw new ClientException( 'Attachment does not belong to issue', ERROR_INVALID_FIELD_VALUE, array( 'file_id' ) );
		}

		$t_project_id = (int)bug_get_field( $this->issue_id, 'project_id' );
		$this->project_push_current( $t_project_id );

		if( bug_is_readonly( $this->issue_id ) ) {
			throw new ClientException(
				sprintf( "Issue '%d' is read-only.", $this->issue_id ),
				ERROR_BUG_READ_ONLY_ACTION_DENIED,
				array( $this->issue_id )
			);
		}

		$t_file_owner_id = file_get_field( $this->file_id, 'user_id' );
		$t_user_id = auth_get_current_user_id();
		$t_current_user_is_file_owner = $t_file_owner_id == $t_user_id;
		$t_can_delete_own_attachments = $this->project_config_get( 'allow_delete_own_attachments' );
		$t_delete_attachments_threshold = $this->project_config_get( 'delete_attachments_threshold' );
		$t_can_delete_any_attachment = access_has_bug_level(
			$t_delete_attachments_threshold,
			$this->issue_id, $t_user_id
		);

		# User must have access to the Issue and be allowed to delete the attachment
		$t_view_bug_threshold = $this->project_config_get( 'view_bug_threshold' );
		if( !( access_has_bug_level( $t_view_bug_threshold, $this->issue_id, $t_user_id )
				&& ( $t_can_delete_any_attachment
					|| $t_can_delete_own_attachments && $t_current_user_is_file_owner
				)
			)
		) {
			throw new ClientException( 'Access denied', ERROR_ACCESS_DENIED );
		}
	}

	/**
	 * Delete the attachment and return its issue id.
	 *
	 * @return array
	 * @throws ClientException
	 */
	protected function process() {
		file_delete( $this->file_id, 'bug' );
		return array( 'issue_id' => $this->issue_id );
	}
}
