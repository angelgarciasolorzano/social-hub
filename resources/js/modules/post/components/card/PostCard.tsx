import type { JSX } from "react";

import type { Post } from "../../types/post";
import FullPostCard from "./FullPostCard";
import PostSummaryCard from "./PostSummaryCard";

interface PostCardProps {
  isFullView?: boolean;
  post: Post;
}

function PostCard({ isFullView = false, post }: PostCardProps): JSX.Element {
  return isFullView ? <FullPostCard post={post} /> : <PostSummaryCard post={post} />;
}

export default PostCard;
