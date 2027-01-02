/* global afterEach, beforeEach, describe, expect, jest, test */

jest.mock(
	"@wordpress/url",
	() => ({ addQueryArgs: (url, args) => `${url}?${new URLSearchParams(args)}` }),
	{ virtual: true }
);

const {
	getEditUrl,
	loadEditorEntity,
	openPageInNewTab,
} = require("../../../src/services/contentNavigation");

const POST_EDITOR_URL = "post.php?post=20&action=edit&referrer=nfd-editor-chat";
const SITE_EDITOR_URL = "site-editor.php?p=%2Fpage%2F20&canvas=edit&referrer=nfd-editor-chat";

const { window: originalWindow, PopStateEvent: originalPopStateEvent } = global;

function mockEditor(editorType) {
	global.window = {
		nfdEditorChat: { editorType },
		history: { pushState: jest.fn() },
		location: { assign: jest.fn() },
		dispatchEvent: jest.fn(),
		open: jest.fn(),
	};
}

beforeEach(() => {
	global.PopStateEvent = class {};
});

afterEach(() => {
	global.window = originalWindow;
	global.PopStateEvent = originalPopStateEvent;
});

describe("Site Editor (block themes)", () => {
	beforeEach(() => mockEditor("site"));

	test("opens pages in the Site Editor and posts in the post editor", () => {
		expect(getEditUrl("page", 20)).toBe(SITE_EDITOR_URL);
		expect(getEditUrl("post", 20)).toBe(POST_EDITOR_URL);
	});

	test("navigates to pages without a full load", () => {
		loadEditorEntity("page", 20);
		expect(window.history.pushState).toHaveBeenCalledWith({}, "", SITE_EDITOR_URL);
		expect(window.location.assign).not.toHaveBeenCalled();
	});
});

describe("post editor (classic themes)", () => {
	beforeEach(() => mockEditor("post"));

	test("opens pages in the post editor", () => {
		expect(getEditUrl("page", 20)).toBe(POST_EDITOR_URL);
	});

	test("navigates to pages with a full load", () => {
		loadEditorEntity("page", 20);
		expect(window.location.assign).toHaveBeenCalledWith(POST_EDITOR_URL);
		expect(window.history.pushState).not.toHaveBeenCalled();
	});

	test("opens pages in the post editor in a new tab", () => {
		openPageInNewTab(20);
		expect(window.open).toHaveBeenCalledWith(POST_EDITOR_URL, "_blank", "noopener,noreferrer");
	});
});
