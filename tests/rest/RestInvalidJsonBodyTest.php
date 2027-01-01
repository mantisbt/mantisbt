<?php
# MantisBT - A PHP based bugtracking system
#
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
 * @copyright Copyright MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 */

namespace Mantis\tests\rest;

/**
 * Test invalid request body handling for REST operations requiring JSON.
 *
 * @group REST
 */
class RestInvalidJsonBodyTest extends RestBase {
	/**
	 * Required JSON payload routes reject missing, empty, malformed, and non-JSON bodies.
	 *
	 * @return void
	 */
	public function testRequiredJsonBodiesRejectInvalidContent(): void {
		$t_response = $this->builder()->post( '/issues', $this->getIssueToAdd() )->send();
		$t_issue = $this->getJson( $t_response, HTTP_STATUS_CREATED )->issue;
		$this->deleteIssueAfterRun( $t_issue->id );

		$t_issue_before = $this->getJson(
			$this->builder()->get( '/issues/' . $t_issue->id )->send()
		)->issues[0];

		$t_routes = array(
			array( 'POST', '/issues' ),
			array( 'POST', '/issues/' . $t_issue->id . '/files' ),
			array( 'POST', '/issues/' . $t_issue->id . '/notes' ),
			array( 'POST', '/issues/' . $t_issue->id . '/relationships' ),
			array( 'PATCH', '/issues/' . $t_issue->id ),
			array( 'POST', '/issues/' . $t_issue->id . '/move' ),
			array( 'POST', '/issues/' . $t_issue->id . '/tags' ),
			array( 'POST', '/projects/' . $this->getProjectId() . '/users' ),
			array( 'PUT', '/projects/' . $this->getProjectId() . '/users' ),
			array( 'POST', '/projects/' . $this->getProjectId() . '/versions' ),
			array( 'PATCH', '/projects/' . $this->getProjectId() . '/versions/1' ),
			array( 'POST', '/projects/' . $this->getProjectId() . '/categories' ),
			array( 'PATCH', '/projects/' . $this->getProjectId() . '/categories/1' ),
			array( 'POST', '/projects/' . $this->getProjectId() . '/subprojects' ),
			array( 'PATCH', '/projects/' . $this->getProjectId() . '/subprojects/1' ),
			array( 'POST', '/projects' ),
			array( 'PATCH', '/projects/' . $this->getProjectId() ),
			array( 'POST', '/users' ),
			array( 'PATCH', '/users/' . $this->userId ),
			array( 'PATCH', '/config' ),
		);
		$t_invalid_bodies = array(
			array( 'body' => null, 'content_type' => null ),
			array( 'body' => '', 'content_type' => 'application/json' ),
			array( 'body' => " \t\n", 'content_type' => 'application/json' ),
			array( 'body' => '{}', 'content_type' => 'application/json' ),
			array( 'body' => '{invalid', 'content_type' => 'application/json' ),
			array( 'body' => '[]', 'content_type' => 'application/json' ),
			array( 'body' => '{"summary":"missing content type"}', 'content_type' => null ),
			array( 'body' => '{"summary":"not JSON media type"}', 'content_type' => 'text/plain' ),
			array( 'body' => '{"summary":"invalid media type"}', 'content_type' => 'application+json' ),
		);

		foreach( $t_routes as $t_route ) {
			foreach( $t_invalid_bodies as $t_invalid_body ) {
				$t_response = $this->sendInvalidRequest(
					$t_route[0],
					$t_route[1],
					$t_invalid_body['body'],
					$t_invalid_body['content_type']
				);
				$this->assertSame(
					HTTP_STATUS_BAD_REQUEST,
					$t_response->getStatusCode(),
					$t_route[0] . ' ' . $t_route[1] . ' should reject an invalid JSON body'
				);
				$this->assertJsonBodyError( $t_response );
			}
		}

		$t_optional_body_routes = array(
			'/issues/' . $t_issue->id . '/monitors',
			'/users/me/token',
			'/users/' . $this->userId . '/token',
			'/projects/' . $this->getProjectId() . '/fields/1',
		);
		$t_invalid_optional_bodies = array(
			array( 'body' => '{invalid', 'content_type' => 'application/json' ),
			array( 'body' => '{"users":[]}', 'content_type' => 'text/plain' ),
			array( 'body' => '{"users":[]}', 'content_type' => 'application+json' ),
		);
		foreach( $t_optional_body_routes as $t_path ) {
			foreach( $t_invalid_optional_bodies as $t_invalid_body ) {
				$t_response = $this->sendInvalidRequest(
					'POST',
					$t_path,
					$t_invalid_body['body'],
					$t_invalid_body['content_type']
				);
				$this->assertSame( HTTP_STATUS_BAD_REQUEST, $t_response->getStatusCode() );
				$this->assertJsonBodyError( $t_response );
			}
		}

		$t_issue_after = $this->getJson(
			$this->builder()->get( '/issues/' . $t_issue->id )->send()
		)->issues[0];
		$this->assertSame( $t_issue_before->summary, $t_issue_after->summary );
		$this->assertSame( $t_issue_before->updated_at, $t_issue_after->updated_at );
	}

	/**
	 * Monitor creation accepts an empty body and monitors the authenticated user.
	 *
	 * @return void
	 */
	public function testOptionalMonitorBodyRemainsOptional(): void {
		$t_response = $this->builder()->post( '/issues', $this->getIssueToAdd() )->send();
		$t_issue = $this->getJson( $t_response, HTTP_STATUS_CREATED )->issue;
		$this->deleteIssueAfterRun( $t_issue->id );

		$this->assertFalse( user_is_monitoring_bug( $this->userId, $t_issue->id ) );

		$t_response = $this->builder()->post( '/issues/' . $t_issue->id . '/monitors', array() )
			->rawBody( '', 'text/plain' )
			->send();
		$this->assertSame( HTTP_STATUS_CREATED, $t_response->getStatusCode() );
		$this->assertTrue( user_is_monitoring_bug( $this->userId, $t_issue->id ) );
	}

	/**
	 * Token creation accepts an empty body and rejects unsupported content.
	 *
	 * @return void
	 */
	public function testOptionalTokenBodyRemainsOptional(): void {
		$t_response = $this->builder()->post( '/users/me/token', array() )->send();
		$t_token = $this->getJson( $t_response, HTTP_STATUS_CREATED );
		$t_token_ids = array( $t_token->id );

		try {
			$this->assertNotEmpty( $t_token->token );
			$t_response = $this->builder()->post( '/users/me/token', array() )
				->rawBody( '', 'text/plain' )
				->send();
			$t_token = $this->getJson( $t_response, HTTP_STATUS_CREATED );
			$t_token_ids[] = $t_token->id;
			$this->assertNotEmpty( $t_token->token );

			$t_response = $this->builder()->post( '/users/me/token', array() )
				->rawBody( '{"name":"invalid media type"}', 'text/plain' )
				->send();
			if( $t_response->getStatusCode() == HTTP_STATUS_CREATED ) {
				$t_token_ids[] = json_decode( $t_response->getBody() )->id;
			}
			$this->assertSame( HTTP_STATUS_BAD_REQUEST, $t_response->getStatusCode() );
			$this->assertJsonBodyError( $t_response );
		} finally {
			foreach( $t_token_ids as $t_token_id ) {
				$t_response = $this->builder()->delete( '/users/me/token/' . $t_token_id )->send();
				$this->assertSame( HTTP_STATUS_NO_CONTENT, $t_response->getStatusCode() );
			}
		}
	}

	/**
	 * Assert the structured client error returned for an invalid request body.
	 *
	 * @param \Psr\Http\Message\ResponseInterface $p_response The response.
	 *
	 * @return void
	 */
	private function assertJsonBodyError( $p_response ): void {
		$t_error = json_decode( $p_response->getBody(), true );
		$this->assertIsArray( $t_error );
		$this->assertSame( 'Invalid or missing JSON request body', $t_error['message'] );
		$this->assertSame( ERROR_INVALID_FIELD_VALUE, $t_error['code'] );
		$this->assertArrayHasKey( 'localized', $t_error );
		$this->assertNotEmpty( $t_error['localized'] );
	}

	/**
	 * Send one request with a raw body, or no body when null is supplied.
	 *
	 * @param string      $p_method      HTTP method.
	 * @param string      $p_path        Request path.
	 * @param string|null $p_body        Raw body, or null for a missing body.
	 * @param string|null $p_content_type Content type, or null when no body is sent.
	 *
	 * @return \Psr\Http\Message\ResponseInterface
	 */
	private function sendInvalidRequest( $p_method, $p_path, $p_body, $p_content_type ) {
		$t_builder = $this->builder();
		switch( $p_method ) {
			case 'POST':
				$t_builder->post( $p_path, array() );
				break;
			case 'PUT':
				$t_builder->put( $p_path, array() );
				break;
			case 'PATCH':
				$t_builder->patch( $p_path, array() );
				break;
		}

		if( $p_body !== null ) {
			$t_builder->rawBody( $p_body, $p_content_type );
		}

		return $t_builder->send();
	}
}
