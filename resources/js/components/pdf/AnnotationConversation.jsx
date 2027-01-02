import React from 'react';
import { formatShortDate } from './feedbackModel.js';

/** Riwayat pesan per anotasi, dipakai oleh sidebar dan panel highlight. */
export default function AnnotationConversation({ annotation, currentUserId }) {
  const messages = annotation.replies?.length
    ? annotation.replies
    : (annotation.reply ? [{ id: 'legacy', user_id: null, user: 'Mahasiswa', body: annotation.reply }] : []);

  if (!messages.length) return null;

  return (
    <div className="mb-2 space-y-2" aria-label="Riwayat tanggapan">
      {messages.map((message, index) => (
        <div key={message.id ?? `legacy-${index}`} className="min-w-0 rounded-md border-l-2 border-brand bg-bg-panel/40 p-2">
          <p className="annotation-conversation__meta text-xs font-semibold text-text-secondary">
            {message.user_id === currentUserId ? 'Anda' : (message.user || 'Mahasiswa')}
            {message.created_at && (
              <time className="ml-1 font-normal tabular-nums" dateTime={message.created_at} title={new Date(message.created_at).toLocaleString('id-ID')}>
                · {formatShortDate(message.created_at)}
              </time>
            )}
          </p>
          <p className="break-words [overflow-wrap:anywhere] whitespace-pre-wrap text-sm">{message.body}</p>
        </div>
      ))}
    </div>
  );
}