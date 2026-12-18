/**
 * WordPress dependencies
 */
import { Button } from "@wordpress/components";
import { __ } from "@wordpress/i18n";

/**
 * Notice shown instead of the chat when the open page/post was built with
 * Elementor. Editor Chat works on Gutenberg blocks, so it cannot read or edit
 * Elementor's structure; the CTA hands the user to Elementor's own editor.
 *
 * @param {Object}  props                   Component props.
 * @param {string}  props.editUrl           Elementor editor URL for the same post.
 * @param {boolean} props.elementorActive   Whether the Elementor plugin is active.
 * @return {Element} The notice.
 */
const ElementorNotice = ({ editUrl, elementorActive }) => {
	const showCta = elementorActive && !!editUrl;

	return (
		<div className="nfd-editor-chat-elementor-notice" role="alert">
			<p className="nfd-editor-chat-elementor-notice__title">
				{__("This page was built with Elementor", "wp-module-editor-chat")}
			</p>
			<p>
				{__(
					"It can't be edited with this editor. You can keep editing it in Elementor.",
					"wp-module-editor-chat"
				)}
			</p>
			{showCta && (
				<div className="nfd-editor-chat-elementor-notice__actions">
					<Button variant="primary" size="small" href={editUrl}>
						{__("Open in Elementor", "wp-module-editor-chat")}
					</Button>
				</div>
			)}
		</div>
	);
};

export default ElementorNotice;