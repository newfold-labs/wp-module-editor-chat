/* global describe, expect, it */

const {
	getElementorInfo,
	isElementorRecord,
	isElementorPluginActive,
} = require("../../../src/utils/elementor");

describe("elementor helpers", () => {
	describe("getElementorInfo", () => {
		it("reads the nfd_editor_chat REST field", () => {
			const record = {
				nfd_editor_chat: {
					is_elementor: true,
					elementor_edit_url: "https://example.com/wp-admin/post.php?post=7&action=elementor",
				},
			};

			expect(getElementorInfo(record)).toEqual({
				isElementor: true,
				editUrl: "https://example.com/wp-admin/post.php?post=7&action=elementor",
			});
			expect(isElementorRecord(record)).toBe(true);
		});

		it("defaults to not Elementor for missing or malformed fields", () => {
			expect(getElementorInfo(null)).toEqual({ isElementor: false, editUrl: "" });
			expect(getElementorInfo({})).toEqual({ isElementor: false, editUrl: "" });
			expect(getElementorInfo({ nfd_editor_chat: { is_elementor: false } })).toEqual({
				isElementor: false,
				editUrl: "",
			});
			expect(isElementorRecord({ nfd_editor_chat: { elementor_edit_url: 42 } })).toBe(false);
		});
	});

	describe("isElementorPluginActive", () => {
		it("accepts boolean and localized string/number flags", () => {
			expect(isElementorPluginActive({ elementorActive: true })).toBe(true);
			expect(isElementorPluginActive({ elementorActive: 1 })).toBe(true);
			expect(isElementorPluginActive({ elementorActive: "1" })).toBe(true);
			expect(isElementorPluginActive({ elementorActive: "" })).toBe(false);
			expect(isElementorPluginActive({})).toBe(false);
		});
	});
});
