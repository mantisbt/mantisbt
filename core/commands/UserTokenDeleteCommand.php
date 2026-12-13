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
require_api( 'api_token_api.php' );

use Mantis\Exceptions\ClientException;

/**
 * A command that creates a user API token.
 */
class UserTokenDeleteCommand extends Command {
	/**
	 * @var integer The user id.
	 */
	private $user_id;

	/**
	 * @var integer The token id.
	 */
	private $token_id;

	/**
	 * Constructor
	 *
	 * @param array $p_data The command data.
	 */
	function __construct( array $p_data ) {
		parent::__construct( $p_data );
	}

	/**
	 * Validate the data.
	 */
	protected function validate() {
		$t_current_user_id = auth_get_current_user_id();
		$this->token_id = helper_parse_id( $this->query( 'id' ), 'id' );
		$this->user_id = helper_parse_id( $this->query( 'user_id', $t_current_user_id ), 'user_id' );

		// any user can create a token for themselves, but only an admin can create for other users.
		if( $t_current_user_id != $this->user_id ) {
			// if not administrator, throw a client exception
			if( !access_has_global_level( config_get_global( 'impersonate_user_threshold' ) ) ) {
				throw new ClientException(
					"User can't create tokens for other users",
					ERROR_ACCESS_DENIED
				);
			}

			// Make sure $this->user_id
			if( !user_exists( $this->user_id ) ) {
				throw new ClientException(
					"User doesn't exist",
					ERROR_USER_BY_ID_NOT_FOUND,
					array( $this->user_id )
				);
			}
		}

		// ensure target user is not protected
		if( user_is_protected( $this->user_id ) ) {
			throw new ClientException(
				"User is protected",
				ERROR_PROTECTED_ACCOUNT
			);
		}

		$t_row = api_token_get( $this->token_id );

		// Return not found if token doesn't exist or target user doesn't own token with specified id.
		if( $t_row === false || (int)$t_row['user_id'] != $this->user_id ) {
			throw new ClientException(
				"Token doesn't exist",
				ERROR_USER_TOKEN_NOT_FOUND,
				array( $this->token_id )
			);
		}
	}

	/**
	 * Process the command.
	 * 
	 * @return array Command response
	 */
	protected function process() {
		api_token_revoke( $this->token_id, $this->user_id );
		return [];
	}
}
