/**
 * WordPress dependencies
 */
import { Button } from "@wordpress/components";
import { __, sprintf } from "@wordpress/i18n";

/**
 * Notice shown instead of the chat when the open page/post was built with a
 * third-party page builder (Elementor, Themify Builder). Editor Chat works on
 * Gutenberg blocks, so it cannot read or edit the builder's structure; the CTA
 * hands the user to that builder's own editor.
 *
 * @param {Object}  props                 Component props.
 * @param {string}  props.editUrl         Builder editor URL for the same post.
 * @param {boolean} props.builderActive   Whether that builder is available in this install.
 * @param {string}  [props.builderLabel]  Builder display name (default "Elementor").
 * @return {Element} The notice.
 */
const ElementorNotice = ({ editUrl, builderActive, builderLabel = "Elementor" }) => {
	const showCta = builderActive && !!editUrl;

	return (
		<div className="nfd-editor-chat-elementor-notice" role="alert">
			<p className="nfd-editor-chat-elementor-notice__title">
				{sprintf(
					/* translators: %s: page builder name, e.g. Elementor or Themify Builder. */
					__("This page was built with %s", "wp-module-editor-chat"),
					builderLabel
				)}
			</p>
			<p>
				{sprintf(
					/* translators: %s: page builder name, e.g. Elementor or Themify Builder. */
					__("It can't be edited with this editor. You can keep editing it in %s.", "wp-module-editor-chat"),
					builderLabel
				)}
			</p>
			{showCta && (
				<div className="nfd-editor-chat-elementor-notice__actions">
					<Button variant="primary" size="small" href={editUrl}>
						{sprintf(
							/* translators: %s: page builder name, e.g. Elementor or Themify Builder. */
							__("Open in %s", "wp-module-editor-chat"),
							builderLabel
						)}
					</Button>
				</div>
			)}
		</div>
	);
};

export default ElementorNotice;
