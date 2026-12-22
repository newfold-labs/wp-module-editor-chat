/**
 * Elementor detection helpers.
 *
 * Elementor-built posts carry an `nfd_editor_chat` REST field (added in PHP
 * from the `_elementor_edit_mode` post meta). These helpers normalize that
 * field so components never guess from rendered markup.
 */

/**
 * Normalize the Elementor info attached to a REST entity record.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {{ isElementor: boolean, editUrl: string }} Detection + Elementor editor URL.
 */
export function getElementorInfo(record) {
	const info = record?.nfd_editor_chat;

	return {
		isElementor: !!info?.is_elementor,
		editUrl: typeof info?.elementor_edit_url === "string" ? info.elementor_edit_url : "",
	};
}

/**
 * Whether a REST entity record was built with Elementor.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {boolean} True when Elementor is the page's builder.
 */
export function isElementorRecord(record) {
	return getElementorInfo(record).isElementor;
}

/**
 * Whether the Elementor plugin is active (localized from PHP).
 *
 * @param {Object} [config] Defaults to `window.nfdEditorChat`.
 * @return {boolean} True when Elementor is active.
 */
export function isElementorPluginActive(config) {
	const source = config ?? (typeof window !== "undefined" ? window.nfdEditorChat : undefined);
	const value = source?.elementorActive;

	return value === true || value === 1 || value === "1";
}
