import { Paperclip } from 'lucide-react';
import { formatDateTime, formatFileSize } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SupportMessage } from '@/types';

/**
 * SP1 (PLT-08): los mensajes de un pedido, del primero al último. Los del soporte van marcados.
 */
export function Conversation({ messages }: { messages: SupportMessage[] }) {
    return (
        <ol className="space-y-3" data-conversation>
            {messages.map((message) => (
                <li
                    key={message.id}
                    data-message={message.id}
                    className={cn(
                        'space-y-2 rounded-lg border p-4 text-sm',
                        message.from_platform &&
                            'border-primary/40 bg-primary/5',
                    )}
                >
                    <p className="flex flex-wrap items-baseline justify-between gap-2">
                        <span className="font-medium">{message.author}</span>
                        <span className="text-xs text-muted-foreground">
                            {formatDateTime(message.created_at)}
                        </span>
                    </p>
                    <p className="break-words whitespace-pre-line">
                        {message.body}
                    </p>
                    {message.attachments.length > 0 && (
                        <ul className="flex flex-wrap gap-2">
                            {message.attachments.map((attachment) => (
                                <li key={attachment.id}>
                                    <a
                                        href={attachment.url}
                                        className="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs hover:bg-accent"
                                    >
                                        <Paperclip className="size-3.5" />
                                        {attachment.name}
                                        <span className="text-muted-foreground">
                                            {formatFileSize(attachment.size)}
                                        </span>
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </li>
            ))}
        </ol>
    );
}
