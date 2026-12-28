import type { SubmitEvent } from "react";

import type { InertiaFormProps } from "@inertiajs/react";
import { useForm } from "@inertiajs/react";

import { store as storePost } from "@/shared/wayfinder/actions/App/Modules/Post/Controllers/PostController";

import type { PostFormData } from "../types/post";

interface UsePostFormOptions {
  onPublished: () => void;
}

interface UsePostFormReturn {
  form: InertiaFormProps<PostFormData>;
  handleSubmit: (event: SubmitEvent<HTMLFormElement>) => void;
}

/**
 * Write a post and publish it; the list of posts loads again from its first page.
 * Use it in a component that stays mounted when the dialog closes: the draft lives here, and only publishing empties it.
 */
export function usePostForm({ onPublished }: UsePostFormOptions): UsePostFormReturn {
  const form = useForm<PostFormData>({
    content: "",
  });

  const handleSubmit = (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault();

    form.submit(storePost(), {
      onSuccess: () => {
        onPublished();
        form.reset();
      },
      preserveScroll: true,
      reset: ["posts"],
    });
  };

  return { form, handleSubmit };
}
