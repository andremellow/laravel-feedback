<?php

namespace Andremellow\Feedback\Enums;

enum AuditAction: string
{
    case TemplateDrafted = 'template_drafted';
    case TemplatePublished = 'template_published';
    case TemplateTested = 'template_tested';
    case SendingEnabled = 'sending_enabled';
    case SendingDisabled = 'sending_disabled';
    case FirstContactRun = 'first_contact_run';
    case ReplyProposed = 'reply_proposed';
    case ReplyApproved = 'reply_approved';
    case DraftEdited = 'draft_edited';
    case DraftRejected = 'draft_rejected';
    case InboundReleased = 'inbound_released';
    case InboundRefetched = 'inbound_refetched';
    case StopRegistered = 'stop_registered';
    case ConversationClosed = 'conversation_closed';
    case ReviewResolved = 'review_resolved';
    case TokenIssued = 'token_issued';
    case TokenRevoked = 'token_revoked';
    case ToolCalled = 'tool_called';
    case Unsubscribed = 'unsubscribed';
    case SubjectForgotten = 'subject_forgotten';
}
