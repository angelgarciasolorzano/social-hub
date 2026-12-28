import type { SharedData } from "@/shared/types";
import type { LikesInfo } from "@/shared/types/likes";

import type { CommentTypeValues } from "../enums/commentType";

interface CommentReplies {
  hasReplies: boolean;
  repliesCount: number;
}

interface CommentRepliedTo {
  id: number;
  name: string;
}

export interface CommentAuthor {
  id: number;
  name: string;
  profilePicture: string;
}

export interface Comment {
  content: null | string;
  createdAt: string;
  editedAt: null | string;
  id: number;
  isDeleted: boolean;
  isMine: boolean;
  likesInfo: LikesInfo;
  repliedTo?: CommentRepliedTo | null;
  repliesInfo: CommentReplies;
  user: CommentAuthor | null;
}

export interface CommentFormData {
  commentable_id: number;
  commentable_type: CommentTypeValues;
  content: string;
}

export interface PaginatedComments {
  data: Comment[];
  next_cursor: string | null;
  next_page_url: string | null;
  path: string;
  per_page: number;
  prev_cursor: string | null;
  prev_page_url: string | null;
}

export type CommentSort = "newest" | "oldest";

export interface LinkedCommentThread {
  comment: Comment;
  reply: Comment | null;
}

export interface DeletedComment {
  id: number;
  permanently: boolean;
}

export interface PostCommentsPageProps extends SharedData {
  comments: PaginatedComments;
  commentSort: CommentSort;
  linkedComment: LinkedCommentThread | null;
  replies?: PaginatedComments;
}

export type CommentsLoadFailure = "more" | "refresh";

export interface CommentContextPreview {
  authorName: string;
  authorProfilePicture: string | null | undefined;
  content: string;
  createdAt: string;
  kind: CommentTypeValues;
}
