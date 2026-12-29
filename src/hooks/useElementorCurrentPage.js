/**
 * WordPress dependencies
 */
import { useSelect } from "@wordpress/data";
import { store as coreDataStore } from "@wordpress/core-data";
import { store as editorDataStore } from "@wordpress/editor";

/**
 * Internal dependencies
 */
import { getElementorInfo, isElementorPluginActive } from "../utils/elementor";

/**
 * Elementor state for the post currently open in the editor.
 *
 * Reads the `nfd_editor_chat` REST field on the current page/post entity so
 * the flag follows SPA navigation in the Site Editor.
 *
 * @return {{ isElementor: boolean, editUrl: string, elementorActive: boolean, postId: number, postType: string }} Elementor state for the current post.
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

	return {
		isElementor,
		editUrl,
		elementorActive: isElementorPluginActive(),
		postId,
		postType,
	};
}
