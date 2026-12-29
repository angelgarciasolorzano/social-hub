import type { SubmitEvent } from "react";
import { useState } from "react";

import type { InertiaFormProps } from "@inertiajs/react";
import { useForm } from "@inertiajs/react";

import { store as storePost } from "@/shared/wayfinder/actions/App/Modules/Post/Controllers/PostController";

import { useTranslation } from "@/shared/hooks";

import type { PostFormData } from "../types/post";

interface UsePostFormOptions {
  onPublished: () => void;
}

interface UsePostFormReturn {
  clearNetworkError: () => void;
  form: InertiaFormProps<PostFormData>;
  handleSubmit: (event: SubmitEvent<HTMLFormElement>) => void;
  networkError: string | undefined;
}

/**
 * Write a post and publish it; the list of posts loads again from its first page.
 * Without a connection, `networkError` has the message to show and the draft stays as it was.
 * Use it in a component that stays mounted when the dialog closes: the draft lives here, and only publishing empties it.
 */
export function usePostForm({ onPublished }: UsePostFormOptions): UsePostFormReturn {
  const { t } = useTranslation();

  const form = useForm<PostFormData>({
    content: "",
  });

  const [networkError, setNetworkError] = useState<string | undefined>(undefined);

  const clearNetworkError = () => {
    setNetworkError(undefined);
  };

  const handleSubmit = (event: SubmitEvent<HTMLFormElement>) => {
    event.preventDefault();

    clearNetworkError();

    form.submit(storePost(), {
      onNetworkError: () => {
        setNetworkError(t("post/form.errors.network"));

        return false;
      },
      onSuccess: () => {
        onPublished();
        form.reset();
      },
      preserveScroll: true,
      reset: ["posts"],
    });
  };

  return { clearNetworkError, form, handleSubmit, networkError };
}
