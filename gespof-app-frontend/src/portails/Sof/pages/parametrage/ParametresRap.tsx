import { Navigate } from "react-router-dom";

/** Accès via dialog depuis la production RAP — pas d'entrée menu autonome. */
export default function ParametresRap() {
  return <Navigate to="/sof/execution/rap/production" replace />;
}
