/* global describe, expect, it */

const {
	getElementorInfo,
	getPageBuilderInfo,
	getThemifyInfo,
	isBuilderPluginActive,
	isElementorPluginActive,
	isElementorRecord,
	isPageBuilderRecord,
	isThemifyBuilderPluginActive,
	isThemifyRecord,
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

	describe("getThemifyInfo", () => {
		it("reads Themify fields from the nfd_editor_chat REST field", () => {
			const record = {
				nfd_editor_chat: {
					is_themify_builder: true,
					themify_edit_url: "https://example.com/my-page/#builder_active",
				},
			};

			expect(getThemifyInfo(record)).toEqual({
				isThemify: true,
				editUrl: "https://example.com/my-page/#builder_active",
			});
			expect(isThemifyRecord(record)).toBe(true);
		});

		it("defaults to not Themify for missing or malformed fields", () => {
			expect(getThemifyInfo(null)).toEqual({ isThemify: false, editUrl: "" });
			expect(getThemifyInfo({ nfd_editor_chat: { themify_edit_url: 42 } })).toEqual({
				isThemify: false,
				editUrl: "",
			});
			expect(isThemifyRecord({})).toBe(false);
		});
	});

	describe("getPageBuilderInfo", () => {
		it("prefers the generic server-provided builder fields", () => {
			const record = {
				nfd_editor_chat: {
					builder: "themify",
					builder_label: "Themify Builder",
					builder_edit_url: "https://example.com/p/#builder_active",
					is_themify_builder: true,
				},
			};

			expect(getPageBuilderInfo(record)).toEqual({
				builder: "themify",
				label: "Themify Builder",
				editUrl: "https://example.com/p/#builder_active",
				isElementor: false,
				isThemify: true,
			});
			expect(isPageBuilderRecord(record)).toBe(true);
		});

		it("derives the builder from specific fields when generic ones are absent", () => {
			expect(
				getPageBuilderInfo({
					nfd_editor_chat: { is_elementor: true, elementor_edit_url: "https://e.test" },
				}).builder
			).toBe("elementor");
			expect(
				getPageBuilderInfo({
					nfd_editor_chat: { is_themify_builder: true, themify_edit_url: "https://t.test" },
				}).label
			).toBe("Themify Builder");
			expect(getPageBuilderInfo({})).toEqual({
				builder: null,
				label: "",
				editUrl: "",
				isElementor: false,
				isThemify: false,
			});
			expect(isPageBuilderRecord({})).toBe(false);
		});
	});

	describe("builder plugin active flags", () => {
		it("reads the Themify localized flag", () => {
			expect(isThemifyBuilderPluginActive({ themifyBuilderActive: true })).toBe(true);
			expect(isThemifyBuilderPluginActive({ themifyBuilderActive: "1" })).toBe(true);
			expect(isThemifyBuilderPluginActive({})).toBe(false);
		});

		it("dispatches per builder key", () => {
			const config = { elementorActive: true, themifyBuilderActive: "" };
			expect(isBuilderPluginActive("elementor", config)).toBe(true);
			expect(isBuilderPluginActive("themify", config)).toBe(false);
			expect(isBuilderPluginActive(null, config)).toBe(false);
			expect(isBuilderPluginActive("unknown", config)).toBe(false);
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
