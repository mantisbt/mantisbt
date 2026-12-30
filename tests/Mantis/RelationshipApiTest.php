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

/**
 * PHPUnit tests for relationship API return types.
 */
class RelationshipApiTest extends MantisCoreBase {

	/**
	 * Initialize the test class and authenticate the test user.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::login();
	}

	/**
	 * Re-establish the database connection and clear relationship caches.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		self::dbConnect();
		$this->clearRelationshipCaches();
	}

	/**
	 * Verify relationship IDs and data-object IDs are integers.
	 *
	 * @return void
	 */
	public function testRelationshipIdsAreIntegers(): void {
		$t_source_bug_id = null;
		$t_destination_bug_id = null;
		$t_relationship_id = null;

		try {
			$t_source_bug_id = $this->createIssue( 'source' );
			$t_destination_bug_id = $this->createIssue( 'destination' );
			$this->assertSame( 0, relationship_exists( $t_source_bug_id, $t_destination_bug_id ) );

			$t_relationship_id = relationship_add(
				$t_source_bug_id,
				$t_destination_bug_id,
				BUG_DUPLICATE,
				false
			);
			$this->assertIsInt( $t_relationship_id );
			$this->assertSame(
				$t_relationship_id,
				relationship_exists( $t_source_bug_id, $t_destination_bug_id )
			);
			$this->assertSame(
				$t_destination_bug_id,
				relationship_get_linked_bug_id( $t_relationship_id, $t_source_bug_id )
			);

			$t_relationship = relationship_get( $t_relationship_id );
			$this->assertIsInt( $t_relationship->id );
			$this->assertIsInt( $t_relationship->src_bug_id );
			$this->assertIsInt( $t_relationship->dest_bug_id );
			$this->assertIsInt( $t_relationship->type );

			$t_source_relationships = relationship_get_all_src( $t_source_bug_id );
			$this->assertCount( 1, $t_source_relationships );
			$this->assertIsInt( $t_source_relationships[0]->id );
			$this->assertIsInt( $t_source_relationships[0]->src_project_id );
			$this->assertIsInt( $t_source_relationships[0]->dest_project_id );

			$t_destination_relationships = relationship_get_all_dest( $t_destination_bug_id );
			$this->assertCount( 1, $t_destination_relationships );
			$this->assertIsInt( $t_destination_relationships[0]->id );
			$this->assertIsInt( $t_destination_relationships[0]->src_project_id );
			$this->assertIsInt( $t_destination_relationships[0]->dest_project_id );
		} finally {
			if( $t_destination_bug_id !== null && bug_exists( $t_destination_bug_id ) ) {
				bug_delete( $t_destination_bug_id );
			}
			$this->clearRelationshipCaches();
			if( $t_source_bug_id !== null && bug_exists( $t_source_bug_id ) ) {
				bug_delete( $t_source_bug_id );
			}
			$this->clearRelationshipCaches();
		}
	}

	/**
	 * Create an issue for a relationship test.
	 *
	 * @param string $p_label Issue label.
	 *
	 * @return int Issue ID.
	 */
	private function createIssue( $p_label ) {
		$t_bug = new \BugData();
		$t_bug->project_id = 1;
		$t_bug->reporter_id = auth_get_current_user_id();
		$t_bug->summary = __CLASS__ . ': ' . $p_label . ' ' . uniqid( '', true );
		$t_bug->description = 'Relationship ID type test.';
		$t_bug->category_id = 1;

		return $t_bug->create();
	}

	/**
	 * Clear relationship result caches.
	 *
	 * @return void
	 */
	private function clearRelationshipCaches(): void {
		global $g_cache_relationships_src, $g_cache_relationships_dest;
		$g_cache_relationships_src = [];
		$g_cache_relationships_dest = [];
	}
}
