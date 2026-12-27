export type SupportChoice = {
    value: string;
    label: string;
    description?: string;
};

export type SupportTicketSummary = {
    id: number;
    subject: string;
    kind: string;
    kind_label: string;
    priority: 'low' | 'normal' | 'high';
    priority_label: string;
    status: 'open' | 'in_progress' | 'resolved';
    status_label: string;
    organization: string;
    condominium: string | null;
    opened_by: string | null;
    created_at: string | null;
    last_message_at: string;
    waiting: boolean;
};

export type SupportAttachment = {
    id: number;
    name: string;
    size: number;
    url: string;
};

export type SupportMessage = {
    id: number;
    from_platform: boolean;
    author: string;
    body: string;
    created_at: string;
    attachments: SupportAttachment[];
};

export type SupportTicketDetail = SupportTicketSummary & {
    resolved_at: string | null;
    page_url: string | null;
    user_agent: string | null;
    opener_email?: string | null;
    messages: SupportMessage[];
};
