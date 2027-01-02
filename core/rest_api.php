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

use Mantis\Exceptions\ClientException;
use Slim\Http\Request;

/**
 * Get a validated JSON object from the request body.
 *
 * @param Request $p_request The request.
 * @param bool    $p_allow_empty Whether an empty request body is allowed.
 *
 * @return array The decoded JSON object.
 * @throws ClientException
 */
function rest_get_json_payload( Request $p_request, $p_allow_empty = false ) {
	$t_body = (string)$p_request->getBody();
	$t_media_type = strtolower( (string)$p_request->getMediaType() );
	$t_is_json_media_type = 'application/json' == $t_media_type ||
		( str_contains( $t_media_type, '/' ) && str_ends_with( $t_media_type, '+json' ) );
	$t_body_is_empty = '' == trim( $t_body );

	if( $p_allow_empty && $t_body_is_empty ) {
		return array();
	}

	if( !$t_is_json_media_type || $t_body_is_empty ) {
		throw new ClientException(
			'Invalid or missing JSON request body',
			ERROR_INVALID_FIELD_VALUE,
			array( 'request body' )
		);
	}

	$t_payload = json_decode( $t_body, true );
	$t_is_json_object = str_starts_with( ltrim( $t_body ), '{' );
	if( JSON_ERROR_NONE != json_last_error() || !$t_is_json_object ) {
		throw new ClientException(
			'Invalid or missing JSON request body',
			ERROR_INVALID_FIELD_VALUE,
			array( 'request body' )
		);
	}

	if( !$p_allow_empty && empty( $t_payload ) ) {
		throw new ClientException(
			'Invalid or missing JSON request body',
			ERROR_INVALID_FIELD_VALUE,
			array( 'request body' )
		);
	}

	return $t_payload;
}
