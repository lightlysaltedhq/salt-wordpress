<?php
/**
 * Salt_Page_Policy_Processor — puts the page's own security policy into the
 * page (ID-4452).
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A tag processor that can add markup after the tag it is on.
 *
 * WP_HTML_Tag_Processor changes attributes and the text of a few elements,
 * but cannot add an element. This queues the markup as a text replacement
 * of no length just past the current tag, from the tag's bookmark, as core's
 * WP_Interactivity_API_Directives_Processor::append_content_after_template_tag_closer()
 * does. get_updated_html() applies it with any attribute changes.
 */
class Salt_Page_Policy_Processor extends WP_HTML_Tag_Processor {

	/**
	 * Queue markup to follow the current tag.
	 *
	 * @param string $html Markup, already escaped.
	 * @return bool False when the processor is not on a tag.
	 */
	public function insert_after_current_tag( string $html ): bool {
		if ( ! $this->set_bookmark( 'salt-page-policy' ) ) {
			return false;
		}
		$after = $this->bookmarks['salt-page-policy']->start + $this->bookmarks['salt-page-policy']->length;
		$this->release_bookmark( 'salt-page-policy' );

		$this->lexical_updates[] = new WP_HTML_Text_Replacement( $after, 0, $html );
		return true;
	}
}
