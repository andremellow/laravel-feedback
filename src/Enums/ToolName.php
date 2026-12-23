<?php

namespace Andremellow\Feedback\Enums;

/** Every tool an assistant can have. There is none to list people, approve, publish, delete or turn sending on. */
enum ToolName: string
{
    case GetFeedbackOverview = 'get_feedback_overview';
    case ListSegments = 'list_segments';
    case ListPublishedTemplates = 'list_published_templates';
    case RunFirstContact = 'run_first_contact';
    case ListConversations = 'list_conversations';
    case GetConversation = 'get_conversation';
    case ProposeReply = 'propose_reply';

    public function ability(): FeedbackAbility
    {
        return match ($this) {
            self::GetFeedbackOverview, self::ListSegments, self::ListPublishedTemplates, self::RunFirstContact => FeedbackAbility::Routine,
            self::ListConversations, self::GetConversation, self::ProposeReply => FeedbackAbility::Support,
        };
    }
}
