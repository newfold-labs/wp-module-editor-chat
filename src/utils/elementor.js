/**
 * Page builder detection helpers (Elementor, Themify Builder).
 *
 * Builder-built posts carry an `nfd_editor_chat` REST field (added in PHP
 * from builder post meta such as `_elementor_edit_mode` or
 * `_themify_builder_settings_json`). These helpers normalize that field so
 * components never guess from rendered markup.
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
 * Normalize the Themify Builder info attached to a REST entity record.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {{ isThemify: boolean, editUrl: string }} Detection + Themify builder URL.
 */
export function getThemifyInfo(record) {
	const info = record?.nfd_editor_chat;

	return {
		isThemify: !!info?.is_themify_builder,
		editUrl: typeof info?.themify_edit_url === "string" ? info.themify_edit_url : "",
	};
}

/**
 * Whether a REST entity record was built with Themify Builder.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {boolean} True when Themify Builder is the page's builder.
 */
export function isThemifyRecord(record) {
	return getThemifyInfo(record).isThemify;
}

/**
 * Normalize the generic page builder info attached to a REST entity record.
 *
 * Prefers the server-provided generic fields (`builder`, `builder_label`,
 * `builder_edit_url`) and falls back to the builder-specific fields.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {{ builder: string|null, label: string, editUrl: string, isElementor: boolean, isThemify: boolean }} Builder state.
 */
export function getPageBuilderInfo(record) {
	const info = record?.nfd_editor_chat;
	const { isElementor, editUrl: elementorEditUrl } = getElementorInfo(record);
	const { isThemify, editUrl: themifyEditUrl } = getThemifyInfo(record);

	if (typeof info?.builder === "string" && info.builder) {
		return {
			builder: info.builder,
			label:
				typeof info.builder_label === "string" && info.builder_label
					? info.builder_label
					: info.builder,
			editUrl: typeof info.builder_edit_url === "string" ? info.builder_edit_url : "",
			isElementor,
			isThemify,
		};
	}

	if (isElementor) {
		return {
			builder: "elementor",
			label: "Elementor",
			editUrl: elementorEditUrl,
			isElementor,
			isThemify,
		};
	}

	if (isThemify) {
		return {
			builder: "themify",
			label: "Themify Builder",
			editUrl: themifyEditUrl,
			isElementor,
			isThemify,
		};
	}

	return { builder: null, label: "", editUrl: "", isElementor: false, isThemify: false };
}

/**
 * Whether a REST entity record was built with a supported third-party builder.
 *
 * @param {Object} [record] REST entity record (page/post).
 * @return {boolean} True when a third-party builder owns the page.
 */
export function isPageBuilderRecord(record) {
	return getPageBuilderInfo(record).builder !== null;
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

/**
 * Whether the Themify Builder is available (localized from PHP).
 *
 * @param {Object} [config] Defaults to `window.nfdEditorChat`.
 * @return {boolean} True when Themify Builder is available.
 */
export function isThemifyBuilderPluginActive(config) {
	const source = config ?? (typeof window !== "undefined" ? window.nfdEditorChat : undefined);
	const value = source?.themifyBuilderActive;

	return value === true || value === 1 || value === "1";
}

/**
 * Whether the given builder (`elementor`, `themify`) is available.
 *
 * @param {string|null} builder  Builder key.
 * @param {Object}      [config] Defaults to `window.nfdEditorChat`.
 * @return {boolean} True when that builder is available in this install.
 */
export function isBuilderPluginActive(builder, config) {
	if (builder === "themify") {
		return isThemifyBuilderPluginActive(config);
	}

	if (builder === "elementor") {
		return isElementorPluginActive(config);
	}

	return false;
}
