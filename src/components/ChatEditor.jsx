/**
 * WordPress dependencies
 */
import { select, useDispatch } from "@wordpress/data";
import { PluginSidebar, PluginSidebarMoreMenuItem } from "@wordpress/editor";
import { useCallback, useEffect, useMemo, useState } from "@wordpress/element";
import { __ } from "@wordpress/i18n";
import { store as interfaceStore } from "@wordpress/interface";

/**
 * Internal dependencies
 */
import EditorChatMessages from "./chat/EditorChatMessages";
import EditorChatActionsProvider from "../context/editorChatActions";
import EditorNavigationProvider from "../context/editorNavigation";
import useChatSlideAnimation from "../hooks/useChatSlideAnimation";
import useEditorChatREST from "../hooks/useEditorChatREST";
import useEditorControls from "../hooks/useEditorControls";
import { IMAGE_BLOCKS, LOGO_BLOCK } from "../services/blockToolbar/blockAI";
import { CHAT_STATUS } from "../hooks/chat/constants";
import {
	clearAllBlockProcessing,
	startBlockProcessing,
	startImageProcessing,
} from "../services/blockToolbar/blockHighlight";
import { CHAT_SEND_EVENT } from "../services/blockToolbar/chatBridge";
import { formatImageEditUserMessage } from "../utils/editorContext";
import logger from "../utils/logger";
import ChatInput from "./chat/ChatInput";
import ElementorNotice from "./chat/ElementorNotice";
import useElementorCurrentPage from "../hooks/useElementorCurrentPage";
import ResumeNotices from "./chat/ResumeNotices";
import StoppedNotice from "./chat/StoppedNotice";
import WelcomeScreen from "./chat/WelcomeScreen";
import SidebarHeader from "./sidebar/SidebarHeader";
import AILogo from "./ui/AILogo";
import EditorEnhancer from "./editor-enhancer/EditorEnhancer";

const SIDEBAR_NAME = "nfd-editor-chat";
const SIDEBAR_SCOPE = "core";

const ChatEditor = () => {
	return (
		<EditorNavigationProvider>
			<ChatEditorContent />
		</EditorNavigationProvider>
	);
};

const ChatEditorContent = () => {
	const { enableComplementaryArea } = useDispatch(interfaceStore);

	useChatSlideAnimation(SIDEBAR_SCOPE, SIDEBAR_NAME);

	const { setShowTemplate } = useEditorControls();
	const {
		isBuilderPage,
		builderLabel,
		builderEditUrl,
		builderActive,
	} = useElementorCurrentPage();
	const [templateLocked, setTemplateLocked] = useState(false);
	const {
		messages,
		isLoading,
		error,
		status,
		activeToolCall,
		toolProgress,
		executedTools,
		pendingTools,
		handleSendMessage,
		handleNewChat,
		handleStopRequest,
		wasStopped,
		conversationId,
		readOnly,
		openConversation,
		pageConflict,
		resolvePageConflict,
		driftInfo,
		dismissDrift,
		resumedPostMissing,
		deleteConversationById,
	} = useEditorChatREST();

	const handleDeleteOpenConversation = useCallback(async () => {
		try {
			await deleteConversationById(conversationId);
		} catch (err) {
			logger.warn("[EditorChat] Could not delete the open conversation:", err);
		}
	}, [deleteConversationById, conversationId]);

	// Phase 1: Enable template mode (show header & footer)
	useEffect(() => {
		const didShowTemplate = setShowTemplate();
		if (didShowTemplate) {
			setTemplateLocked(true);
		}
	}, [setShowTemplate]);

	// Chat sends (input/welcome screen): if a supported block is selected,
	// trigger the same processing effect used by the toolbar popover.
	const sendWithBlockFeedback = useCallback(
		(apiMessage, displayMessage = apiMessage, ...rest) => {
			// Third-party builder pages (Elementor, Themify Builder) have no editable block tree here.
			if (isBuilderPage) {
				return undefined;
			}
			const selected = select("core/block-editor").getSelectedBlock();
			let enrichedMessage = apiMessage;
			let editClientId = null;
			if (selected) {
				if (IMAGE_BLOCKS.has(selected.name) || selected.name === LOGO_BLOCK) {
					startImageProcessing(selected.clientId);
					editClientId = selected.clientId;
				} else {
					startBlockProcessing(selected.clientId);
				}
				enrichedMessage = formatImageEditUserMessage(apiMessage, selected.clientId);
			}
			return handleSendMessage(enrichedMessage, displayMessage, editClientId, ...rest);
		},
		[handleSendMessage, isBuilderPage]
	);

	// Listen for messages dispatched from the block toolbar popover.
	useEffect(() => {
		const handler = (e) => {
			const message = e.detail?.message;
			if (!message || isBuilderPage) return;

			const clientId = e.detail?.clientId || null;
			const enrichedMessage = formatImageEditUserMessage(message, clientId);

			enableComplementaryArea(SIDEBAR_SCOPE, SIDEBAR_NAME);
			handleSendMessage(enrichedMessage, message, clientId);
		};
		window.addEventListener(CHAT_SEND_EVENT, handler);
		return () => window.removeEventListener(CHAT_SEND_EVENT, handler);
	}, [enableComplementaryArea, handleSendMessage, isBuilderPage]);

	// Phase 2: After template is locked (site editor), or immediately on post block editor.
	useEffect(() => {
		const isPostEditor = window.nfdEditorChat?.editorType === "post";
		if (templateLocked || isPostEditor) {
			enableComplementaryArea(SIDEBAR_SCOPE, SIDEBAR_NAME);
		}
	}, [templateLocked, enableComplementaryArea]);

	// If the AI errors out the block attributes never change, so the processing
	// effects would stay stuck. Clear them immediately on error.
	useEffect(() => {
		if (status === CHAT_STATUS.ERROR) {
			clearAllBlockProcessing();
		}
	}, [status]);

	// Disable new chat button when there are no messages (brand new chat)
	const isNewChatDisabled = messages.length === 0;

	// Filter out internal message types from rendering
	// - notification: system context for the AI, not user-facing
	const visibleMessages = useMemo(
		() => messages.filter((msg) => msg.type !== "notification"),
		[messages]
	);

	const historyActions = useMemo(
		() => ({
			onOpen: openConversation,
			activeConversationId: conversationId,
			onActiveDeleted: handleNewChat,
			isDisabled: isLoading,
		}),
		[openConversation, conversationId, handleNewChat, isLoading]
	);

	return (
		<EditorChatActionsProvider
			handleNewChat={handleNewChat}
			isNewChatDisabled={isNewChatDisabled}
			history={historyActions}
		>
			<EditorEnhancer />
			<PluginSidebarMoreMenuItem
				scope={SIDEBAR_SCOPE}
				target={SIDEBAR_NAME}
				icon={<AILogo width={24} height={24} />}
			>
				{__("AI Chat Editor", "wp-module-editor-chat")}
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				scope={SIDEBAR_SCOPE}
				identifier={SIDEBAR_NAME}
				className="nfd-editor-chat-sidebar"
				closeLabel={__("Close AI Chat Editor", "wp-module-editor-chat")}
				icon={<AILogo width={24} height={24} />}
				headerClassName="nfd-editor-chat-sidebar__header"
				panelClassName="nfd-editor-chat-sidebar__panel"
				header={
					<SidebarHeader
						onNewChat={handleNewChat}
						isNewChatDisabled={isNewChatDisabled}
					/>
				}
			>
				<div className="nfd-editor-chat-sidebar__content">
					{isBuilderPage && (
						<ElementorNotice
							editUrl={builderEditUrl}
							builderActive={builderActive}
							builderLabel={builderLabel}
						/>
					)}
					<ResumeNotices
						pageConflict={pageConflict}
						onResolveConflict={resolvePageConflict}
						resumedPostMissing={resumedPostMissing}
						onDeleteChat={handleDeleteOpenConversation}
						readOnly={readOnly}
						driftInfo={driftInfo}
						onDismissDrift={dismissDrift}
						disabled={isLoading}
					/>
					{visibleMessages.length === 0 ? (
						isBuilderPage ? null : <WelcomeScreen onSendMessage={sendWithBlockFeedback} />
					) : (
						<EditorChatMessages
							messages={visibleMessages}
							isLoading={isLoading}
							error={error}
							status={status}
							activeToolCall={activeToolCall}
							toolProgress={toolProgress}
							executedTools={executedTools}
							pendingTools={pendingTools}
						/>
					)}
					{wasStopped && visibleMessages.length > 0 && <StoppedNotice />}
					<ChatInput
						onSendMessage={sendWithBlockFeedback}
						onStopRequest={handleStopRequest}
						disabled={isLoading || readOnly || isBuilderPage}
					/>
				</div>
			</PluginSidebar>
		</EditorChatActionsProvider>
	);
};

export default ChatEditor;
