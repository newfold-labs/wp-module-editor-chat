/**
 * WordPress dependencies
 */
import { useSelect } from "@wordpress/data";
import { store as coreDataStore } from "@wordpress/core-data";
import { store as editorDataStore } from "@wordpress/editor";

/**
 * Internal dependencies
 */
import {
	getElementorInfo,
	getPageBuilderInfo,
	getThemifyInfo,
	isBuilderPluginActive,
	isElementorPluginActive,
	isThemifyBuilderPluginActive,
} from "../utils/elementor";

/**
 * Page builder state for the post currently open in the editor.
 *
 * Reads the `nfd_editor_chat` REST field on the current page/post entity so
 * the flags follow SPA navigation in the Site Editor. `builder` is the
 * generic view (`elementor`, `themify`, or null) used to guard the chat.
 *
 * @return {{ isElementor: boolean, editUrl: string, elementorActive: boolean, isThemify: boolean, themifyEditUrl: string, themifyActive: boolean, builder: string|null, builderLabel: string, builderEditUrl: string, builderActive: boolean, isBuilderPage: boolean, postId: number, postType: string }} Builder state for the current post.
 */
export default function useElementorCurrentPage() {
	const { postId, postType, record } = useSelect((select) => {
		const editor = select(editorDataStore);
		const id = editor?.getCurrentPostId?.() ?? 0;
		const type = editor?.getCurrentPostType?.() ?? "";

		return {
			postId: id,
			postType: type,
			record: id && type ? select(coreDataStore).getEntityRecord("postType", type, id) : null,
		};
	}, []);

	const { isElementor, editUrl } = getElementorInfo(record);
	const { isThemify, editUrl: themifyEditUrl } = getThemifyInfo(record);
	const pageBuilder = getPageBuilderInfo(record);

	return {
		isElementor,
		editUrl,
		elementorActive: isElementorPluginActive(),
		isThemify,
		themifyEditUrl,
		themifyActive: isThemifyBuilderPluginActive(),
		builder: pageBuilder.builder,
		builderLabel: pageBuilder.label,
		builderEditUrl: pageBuilder.editUrl,
		builderActive: isBuilderPluginActive(pageBuilder.builder),
		isBuilderPage: pageBuilder.builder !== null,
		postId,
		postType,
	};
}
