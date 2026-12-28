const LINKED_COMMENT_PARAM = "comment";

/**
 * Read the comment a post page links to, as it is in the URL, or null when it links to none.
 */
export function readLinkedCommentParam(pageUrl: string): null | string {
  return new URL(pageUrl, window.location.origin).searchParams.get(LINKED_COMMENT_PARAM);
}

/**
 * Take the linked comment out of the URL. The other parameters and the hash stay.
 */
export function withoutLinkedCommentParam(pageUrl: string): string {
  const { hash, pathname, searchParams } = new URL(pageUrl, window.location.origin);

  searchParams.delete(LINKED_COMMENT_PARAM);

  const query = searchParams.toString();

  return `${pathname}${query === "" ? "" : `?${query}`}${hash}`;
}
