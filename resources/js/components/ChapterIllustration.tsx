import { type ChapterView, illustrationUrl } from '../api';

/** La ilustración del capítulo, si ya existe. Tamaño reservado (16:9) para que el texto no salte. */
export function ChapterIllustration({ chapter, eager = false }: { chapter: ChapterView; eager?: boolean }) {
  if (!chapter.illustrated) return null;
  return (
    <img
      className="chapter-illustration"
      src={illustrationUrl(chapter.id)}
      alt={`Ilustración de «${chapter.title}»`}
      width={1792}
      height={1024}
      loading={eager ? 'eager' : 'lazy'}
      decoding="async"
    />
  );
}
